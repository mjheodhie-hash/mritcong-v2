<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\RegistrationPrivacy;
use App\Services\PolicyContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'policies'=>[
                'registration'=>$this->scope('participant')->orderByDesc('version')->get(['id','title','content','version','status','published_at']),
                'personnel'=>$this->scope('personnel')->orderByDesc('version')->get(['id','title','content','version','status','published_at']),
            ],
            'legacyRegistration'=>DB::table('privacy_policies')->whereIn('audience',['participant','representative'])
                ->where(fn($q)=>$q->where('audience','representative')->orWhereNotNull('congress_edition_id'))
                ->orderByDesc('published_at')->orderByDesc('id')->get(['id','audience','congress_edition_id','title','content','version','status','published_at']),
        ]);
    }

    public function publish(Request $request)
    {
        $v=$request->validate(['audience'=>'required|in:registration,personnel','content'=>'required|string|min:100|max:20000',
            'base_version'=>'required|integer|min:0']);
        $content=trim(str_replace(["\r\n","\r"],"\n",$v['content']));
        if (mb_strlen($content)<100 || str_contains($content,"\0")||preg_match('/\[(?:CONFIRM|INSERT|TODO|TBD)[^\]]*\]/i',$content))
            throw ValidationException::withMessages(['content'=>'Provide complete policy content and remove unresolved placeholders before publishing.']);
        try { $content=PolicyContent::normalize($content); }
        catch (\InvalidArgumentException|\JsonException) { throw ValidationException::withMessages(['content'=>'Invalid or incomplete policy formatting. Use at least 100 characters of readable text and safe links.']); }
        DB::transaction(function()use($request,$v,$content){
            $admin=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->where('account_type','super_admin')
                ->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($admin,403);
            // Serialize with registration submissions. Existing acknowledgment records remain immutable.
            DB::table('congress_editions')->where('is_current',true)->lockForUpdate()->get();
            DB::statement('LOCK TABLE privacy_policies IN SHARE ROW EXCLUSIVE MODE');
            $registration=$v['audience']==='registration';
            $audience=$registration?'participant':'personnel';
            $title=$registration?RegistrationPrivacy::TITLE:'Personnel Privacy Policy';
            $scope=$this->scope($audience);
            $latest=(int)(clone $scope)->max('version');
            if ($latest!==(int)$v['base_version']) throw ValidationException::withMessages(['content'=>'A policy changed. Reload before publishing.']);
            $hash=hash('sha256',$content); $current=(clone $scope)->where('status','published')->first();
            if ($current && $current->title===$title && hash_equals($current->content_hash,$hash)) return;
            $now=now();
            (clone $scope)->where('status','published')->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);
            // Only global legacy representative notices retire. Edition-scoped historical notices remain intact.
            if($registration) $this->scope('representative')->where('status','published')->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);
            $id=DB::table('privacy_policies')->insertGetId(['audience'=>$audience,'version'=>$latest+1,
                'title'=>$title,'content'=>$content,'content_hash'=>$hash,'status'=>'published','created_by'=>$admin->id,'published_by'=>$admin->id,
                'published_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'actor_type'=>'personnel','actor_user_id'=>$admin->id,
                'actor_role'=>'super_admin','module'=>'privacy','action'=>'privacy.published','subject_type'=>'privacy_policy','subject_id'=>(string)$id,
                'result'=>'success','metadata'=>json_encode(['category'=>$v['audience'],'version'=>$latest+1,'content_hash'=>$hash],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        },3);
        // A new personnel version requires the publishing admin to acknowledge it too.
        if ($v['audience']==='personnel') return $request->header('X-Inertia') ? Inertia::location(route('personnel.privacy.show')) : redirect()->route('personnel.privacy.show',[],303);
        return back(303);
    }
}
