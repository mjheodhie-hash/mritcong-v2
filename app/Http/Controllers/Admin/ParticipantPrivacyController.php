<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ParticipantPrivacyController extends Controller
{
    private function scope(string $audience)
    {
        return DB::table('privacy_policies')->whereNull('congress_edition_id')->where('audience',$audience);
    }
    public function index()
    {
        return Inertia::render('admin/participant-privacy',[
            'policies'=>collect(['participant','representative'])->mapWithKeys(fn($a)=>[$a=>$this->scope($a)->orderByDesc('version')
                ->get(['id','title','content','version','status','published_at'])]),
        ]);
    }
    public function publish(Request $request)
    {
        $v=$request->validate(['audience'=>'required|in:participant,representative','content'=>'required|string|min:100|max:20000',
            'base_version'=>'required|integer|min:0','approved'=>'required|accepted','current_password'=>'required|string|max:128','reason'=>'required|string|max:1000']);
        $content=trim(str_replace(["\r\n","\r"],"\n",$v['content']));
        if (str_contains($content,"\0")||preg_match('/\[(?:CONFIRM|INSERT|TODO|TBD)[^\]]*\]/i',$content))
            throw ValidationException::withMessages(['content'=>'Remove unresolved placeholders before publishing.']);
        DB::transaction(function()use($request,$v,$content){
            $admin=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->where('account_type','super_admin')
                ->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($admin,403);
            if (!Hash::check($v['current_password'],$admin->password)) throw ValidationException::withMessages(['current_password'=>'Incorrect password.']);
            // Serialize against registration submission and edition changes.
            DB::table('congress_editions')->where('is_current',true)->lockForUpdate()->get();
            DB::statement('LOCK TABLE privacy_policies IN SHARE ROW EXCLUSIVE MODE');
            $scope=$this->scope($v['audience']);
            $latest=(int)(clone $scope)->max('version');
            if ($latest!==(int)$v['base_version']) throw ValidationException::withMessages(['content'=>'A policy changed. Reload before publishing.']);
            $hash=hash('sha256',$content); $current=(clone $scope)->where('status','published')->first();
            if ($current && hash_equals($current->content_hash,$hash)) return;
            $now=now();
            (clone $scope)->where('status','published')->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);
            $id=DB::table('privacy_policies')->insertGetId(['audience'=>$v['audience'],'version'=>$latest+1,
                'title'=>$v['audience']==='participant'?'Participant Privacy Notice':'Representative Privacy Notice',
                'content'=>$content,'content_hash'=>$hash,'status'=>'published','created_by'=>$admin->id,'published_by'=>$admin->id,
                'published_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'actor_type'=>'personnel','actor_user_id'=>$admin->id,
                'actor_role'=>'super_admin','module'=>'privacy','action'=>'privacy.published','subject_type'=>'privacy_policy','subject_id'=>(string)$id,
                'result'=>'success','reason'=>$v['reason'],'metadata'=>json_encode(['version'=>$latest+1,'content_hash'=>$hash],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        });
        return back(303);
    }
}
