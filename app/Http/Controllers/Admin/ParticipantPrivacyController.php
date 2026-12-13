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
                'registration'=>$this->scope('participant')->orderByDesc('version')->get(['id','title','content','content_hash','version','status','published_at']),
                'personnel'=>$this->scope('personnel')->orderByDesc('version')->get(['id','title','content','content_hash','version','status','published_at']),
            ],
            'legacyRegistration'=>DB::table('privacy_policies')->whereIn('audience',['participant','representative'])
                ->where(fn($q)=>$q->where('audience','representative')->orWhereNotNull('congress_edition_id'))
                ->orderByDesc('published_at')->orderByDesc('id')->get(['id','audience','congress_edition_id','title','content','version','status','published_at']),
        ]);
    }

    public function publish(Request $request)
    {
        $v=$request->validate(['audience'=>'required|in:unified,registration,personnel','content'=>'required|string|max:20000',
            'base_version'=>'required|integer|min:0','operation'=>'sometimes|in:draft,publish','draft_hash'=>'nullable|string|size:64']);
        $content=trim(str_replace(["\r\n","\r"],"\n",$v['content']));
        $savingDraft=($v['operation']??'publish')==='draft';
        if (!$savingDraft && (mb_strlen($content)<100 || str_contains($content,"\0")||preg_match('/\[(?:CONFIRM|INSERT|TODO|TBD)[^\]]*\]/i',$content)))
            throw ValidationException::withMessages(['content'=>'Provide complete policy content and remove unresolved placeholders before publishing.']);
        try { $content=$savingDraft?PolicyContent::normalizeDraft($content):PolicyContent::normalize($content); }
        catch (\InvalidArgumentException|\JsonException) { throw ValidationException::withMessages(['content'=>'Invalid policy formatting. Publication requires at least 100 characters of readable text and safe links.']); }
        DB::transaction(function()use($request,$v,$content,$savingDraft){
            $admin=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->where('account_type','super_admin')
                ->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($admin,403);
            // Serialize with registration submissions. Existing acknowledgment records remain immutable.
            DB::table('congress_editions')->where('is_current',true)->lockForUpdate()->get();
            DB::statement('LOCK TABLE privacy_policies IN SHARE ROW EXCLUSIVE MODE');
            $unified=$v['audience']==='unified';
            if (!$unified && app(RegistrationPrivacy::class)->allAudiences()) {
                throw ValidationException::withMessages(['content'=>'Edit the unified MRITCONG Privacy Notice instead.']);
            }
            $registration=$unified||$v['audience']==='registration';
            $audience=$registration?'participant':'personnel';
            $title=$unified?RegistrationPrivacy::ALL_AUDIENCES_TITLE:($registration?RegistrationPrivacy::TITLE:'Personnel Privacy Policy');
            $scope=$this->scope($audience);
            $last=(clone $scope)->orderByDesc('version')->first();
            $latest=(int)($last->version??0);
            if ($latest!==(int)$v['base_version']) throw ValidationException::withMessages(['content'=>'A policy changed. Reload before saving.']);
            $draft=$last && $last->status==='draft'?$last:null;
            if ($draft && !hash_equals($draft->content_hash,$v['draft_hash']??'')) throw ValidationException::withMessages(['content'=>'The saved draft changed. Reload before saving.']);
            $hash=hash('sha256',$content); $current=(clone $scope)->where('status','published')->first();
            if (!$savingDraft && !$draft && $current && $current->title===$title && hash_equals($current->content_hash,$hash)) return;
            $now=now(); $version=$draft?$latest:$latest+1;
            $values=['title'=>$title,'content'=>$content,'content_hash'=>$hash,'updated_at'=>$now];
            if (!$savingDraft) {
                (clone $scope)->where('status','published')->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);
                if($registration) $this->scope('representative')->where('status','published')->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);
                if($unified) $this->scope('personnel')->where('status','published')->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);
                $values+=['status'=>'published','published_by'=>$admin->id,'published_at'=>$now];
            } else {
                $values+=['status'=>'draft'];
            }
            if ($draft) {
                $id=$draft->id;
                DB::table('privacy_policies')->where('id',$id)->where('status','draft')->update($values);
            } else {
                $id=DB::table('privacy_policies')->insertGetId($values+['audience'=>$audience,'version'=>$version,'created_by'=>$admin->id,'created_at'=>$now]);
            }
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'actor_type'=>'personnel','actor_user_id'=>$admin->id,
                'actor_role'=>'super_admin','module'=>'privacy','action'=>$savingDraft?'privacy.draft_saved':'privacy.published','subject_type'=>'privacy_policy','subject_id'=>(string)$id,
                'result'=>'success','metadata'=>json_encode(['category'=>$v['audience'],'version'=>$version,'content_hash'=>$hash],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        },3);
        // A new personnel version requires the publishing admin to acknowledge it too.
        if (!$savingDraft && in_array($v['audience'],['personnel','unified'],true)) return $request->header('X-Inertia') ? Inertia::location(route('personnel.privacy.show')) : redirect()->route('personnel.privacy.show',[],303);
        \App\Services\WorkspaceNotice::success($savingDraft ? 'Privacy policy draft saved.' : 'Privacy policy published.');
        return back(303);
    }
}
