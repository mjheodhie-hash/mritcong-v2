<?php

namespace App\Http\Controllers;

use App\Services\IndividualRegistration;
use App\Services\PersonnelAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class RegistrationReviewController extends Controller
{
    private function edition(Request $request, bool $lock=false): ?object
    {
        $q=DB::table('congress_editions')->where('is_current',true)->where('status','published');
        $e=($lock?$q->lockForUpdate():$q)->first();
        if ($e) abort_unless(app(PersonnelAuthorization::class)->allows($request->user(),'registration.view',$e->id),403);
        else abort_unless($request->user()->can('mritcong.admin'),403);
        return $e;
    }

    public function index(Request $request)
    {
        $e=$this->edition($request);
        $search=$request->query('search','');
        $status=$request->query('status','all');
        $kind=$request->query('kind','all');
        $sort=$request->query('sort','newest');
        $payment=$request->query('payment','all');
        $institution=$request->query('institution','all');
        abort_unless(is_string($payment)&&in_array($payment,['all','free','pending','on_hold','verified','rejected'],true)&&is_string($institution)&&($institution==='all'||filter_var($institution,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])!==false),422);
        abort_unless(is_string($search) && mb_strlen($search)<=100 && in_array($status,['all','pending','on_hold','approved','rejected','cancelled'],true)
            && in_array($kind,['all','individual','bulk'],true) && in_array($sort,['newest','oldest','name_asc','name_desc'],true),422);
        $search=trim($search);
        $rows=$e ? DB::table('registrations as r')->leftJoin('payment_claims as c','c.registration_id','=','r.id')
            ->leftJoin('edition_payment_methods as m','m.id','=','c.edition_payment_method_id')
            ->where('r.congress_edition_id',$e->id)
            ->where(fn($q)=>$q->whereNotIn('c.status',['superseded'])->orWhere(fn($q)=>$q->whereNull('c.id')->where('r.amount_due_centavos',0)))
            ->when($status!=='all',fn($q)=>$q->where('r.status',$status))
            ->when($kind!=='all',fn($q)=>$q->where('r.kind',$kind))
            ->when($institution!=='all',fn($q)=>$q->where('r.institution_id',$institution))
            ->when($payment==='free',fn($q)=>$q->where('r.amount_due_centavos',0))
            ->when(!in_array($payment,['all','free'],true),fn($q)=>$q->where('c.status',$payment))
            ->when($search!=='',fn($q)=>$q->where(function($q)use($search){
                $q->where('r.reference_code','ilike','%'.$search.'%')->orWhere('r.contact_name','ilike','%'.$search.'%')
                  ->orWhere('r.contact_email','ilike','%'.$search.'%')->orWhere('r.institution_name_snapshot','ilike','%'.$search.'%')
                  ->orWhereExists(function($q)use($search){
                      $q->selectRaw('1')->from('participants as p')->join('attendee_identities as ai',function($j){
                          $j->on('ai.participant_id','=','p.id')->on('ai.occupant_version','=','p.occupant_version');
                      })->whereColumn('p.registration_id','r.id')->where('ai.attendee_code','ilike','%'.$search.'%');
                  });
            }))
            ->when($sort==='name_asc',fn($q)=>$q->orderByRaw('LOWER(r.contact_name) ASC'))
            ->when($sort==='name_desc',fn($q)=>$q->orderByRaw('LOWER(r.contact_name) DESC'))
            ->orderBy('r.id',$sort==='oldest'?'asc':'desc')->paginate(25,['r.id','r.reference_code',DB::raw("(SELECT ai.attendee_code FROM participants p JOIN attendee_identities ai ON ai.participant_id=p.id AND ai.occupant_version=p.occupant_version WHERE p.registration_id=r.id AND r.kind='individual' ORDER BY p.slot_number LIMIT 1) AS attendee_code"),'r.contact_name','r.contact_email','r.contact_number','r.additional_fields',DB::raw("(SELECT verified_at FROM registration_email_verifications ev WHERE ev.ticket_key=r.public_id AND ev.congress_edition_id=r.congress_edition_id AND ev.kind=r.kind AND ev.email=lower(r.contact_email)) AS registration_email_verified_at"),
                DB::raw("(SELECT status FROM email_messages em WHERE em.registration_id=r.id AND em.kind='registration_approved' ORDER BY em.id DESC LIMIT 1) AS email_status"),'r.kind','r.source','r.internal_reason',DB::raw("(SELECT id FROM registration_files f WHERE f.registration_id=r.id AND f.kind='internal_evidence' LIMIT 1) AS internal_evidence_id"),'r.participant_count' ,'r.paid_slots','r.free_slots','r.declared_faculty_count','r.institution_name_snapshot','r.status','r.amount_due_centavos','r.review_reason','c.submitted_reference','c.submitted_amount_centavos',
                'c.id as claim_id','c.status as payment_status','c.receipt_file_id','m.provider_name','m.account_name','m.account_number',DB::raw("EXISTS (SELECT 1 FROM qr_credentials q WHERE q.registration_id = r.id AND q.revoked_at IS NULL AND (q.expires_at IS NULL OR q.expires_at > CURRENT_TIMESTAMP)) AS has_ticket")])->withQueryString() : null;
        if($rows)$rows->getCollection()->transform(function($row){$row->custom_answers=json_decode($row->additional_fields??'{}',true)['custom_answers']??[];unset($row->additional_fields);return $row;});
        $canReview=$e && ($request->user()->can('mritcong.registration.manage',$e->id)||$request->user()->can('mritcong.finance.reconcile',$e->id));
        return Inertia::render('admin/registration-review',[
            'edition'=>$e?->title,'rows'=>$rows,'search'=>$search,'status'=>$status,'kind'=>$kind,'sort'=>$sort,'payment'=>$payment,'institution'=>$institution,'institutions'=>$e?DB::table('registrations')->where('congress_edition_id',$e->id)->groupBy('institution_id')->selectRaw('institution_id as id,min(institution_name_snapshot) as name')->orderBy('name')->get():[],'canReview'=>(bool)$canReview,'canCorrect'=>(bool)($e && $request->user()->can('mritcong.registration.manage',$e->id)),
            'internalAvailable'=>(bool)($e && $e->congress_date && $e->congress_date>=now('Asia/Manila')->toDateString() && $request->user()->can('mritcong.registration.manage',$e->id) && DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->where(fn($q)=>$q->where('automatic_registration',true)->orWhere('internal_participant_enabled',true))->exists()),
            'substitution'=>$e && $request->user()->can('mritcong.registration.manage',$e->id)?$this->substitutionContext($e):null,
        ]);
    }

    public function roster(Request $request,int $registration)
    {
        $e=$this->edition($request);abort_unless($e,404);
        $r=DB::table('registrations')->where('id',$registration)->where('congress_edition_id',$e->id)->whereIn('kind',['individual','bulk'])->first();abort_unless($r,404);
        $members=DB::table('participants')->where('registration_id',$r->id)->orderBy('slot_number')->get(['id','occupant_version','full_name','email','contact_number','role','role_detail','fee_class','status','bulk_verification_required','bulk_email_verified_at',DB::raw("(SELECT em.status FROM email_messages em WHERE em.kind='bulk_member_verification' AND em.participant_id=participants.id AND em.occupant_version=participants.occupant_version AND em.recipient_email=participants.email ORDER BY em.id DESC LIMIT 1) AS verification_delivery"),DB::raw('(SELECT ai.attendee_code FROM attendee_identities ai WHERE ai.participant_id=participants.id AND ai.occupant_version=participants.occupant_version) AS attendee_code'),DB::raw('(SELECT COALESCE(MAX(revision_number),0) FROM participant_revisions pr WHERE pr.participant_id=participants.id) AS revision_number')]);
        $members->each(function($p)use($r){
            $p->confirmation_status=$r->status==='rejected'||$r->status==='cancelled'?$r->status:($p->status!=='active'?'removed':(!\App\Services\BulkMemberVerification::verified($p)?'awaiting_verification':($r->status==='approved'?'confirmed':'awaiting_review')));
        });
        return response()->json($members)->header('Cache-Control','private, no-store')->header('X-Roster-Review-Version',$this->rosterVersion($members));
    }

    private function rosterVersion(iterable $members): string
    {
        $rows=[];
        foreach($members as $m)$rows[]=[(int)$m->id,$m->full_name,$m->email,$m->contact_number,$m->role,$m->role_detail,$m->status,(int)$m->revision_number];
        return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
    }

    private function rosterError(string $message): never
    {
        throw ValidationException::withMessages(['roster'=>$message]);
    }

    private function memberValues(array|object $member): array
    {
        $m=(array)$member;
        return ['full_name'=>$m['full_name'],'email'=>$m['email']?mb_strtolower($m['email']):null,'contact_number'=>$m['contact_number'],'role'=>$m['role'],'role_detail'=>$m['role_detail']]+array_filter(array_intersect_key($m,array_flip(['education_level','program','year_level'])),fn($value)=>$value!==null);
    }

    private function sameValues(array $a,array $b): bool
    {
        ksort($a);ksort($b);return $a===$b;
    }

    // The original evidence remains immutable. Only a contiguous, audited correction
    // chain can explain differences between the original and the operational roster.
    private function verifiedRoster(object $r): \Illuminate\Support\Collection
    {
        $f=DB::table('registration_files')->where('registration_id',$r->id)->where('kind','roster')->sole();
        if($f->disk!=='local'||!preg_match('/\Aregistration-rosters\/[a-f0-9-]{36}\.(csv|tsv|txt|xlsx|ods)\z/D',$f->storage_path)||!Storage::disk('local')->exists($f->storage_path))$this->rosterError('Original roster is missing.');
        $bytes=Storage::disk('local')->get($f->storage_path);
        if(!hash_equals($f->sha256,hash('sha256',$bytes)))$this->rosterError('Original roster failed integrity verification.');
        $setting=\App\Models\EditionSetting::findOrFail($r->edition_setting_id);
        $metadata=json_decode($r->additional_fields??'{}',true,512,JSON_THROW_ON_ERROR);
        $format=pathinfo($f->storage_path,PATHINFO_EXTENSION);
        if($format!==($metadata['roster_format']??'csv'))$this->rosterError('Original roster format changed.');
        $members=\App\Services\BulkRoster::parseBytes($bytes,['s'=>$setting],$metadata['roster_mapping']??null,$format,$metadata['roster_worksheet']??null,in_array($metadata['roster_schema']??1,[2,3],true),($metadata['roster_schema']??1)===3);
        $saved=DB::table('participants')->where('registration_id',$r->id)->orderBy('slot_number')->lockForUpdate()->get();
        if(count($members)!==(int)$r->participant_count||$saved->count()!==count($members))$this->rosterError('Roster count changed.');
        $history=DB::table('participant_revisions')->where('registration_id',$r->id)->orderBy('revision_number')->get()->groupBy('participant_id');
        foreach($members as $i=>$member){
            $p=$saved[$i];$expected=$this->memberValues($member);$revision=0;
            if((int)$p->slot_number!==$i+1||(int)$p->occupant_version!==1||$p->status!=='active')$this->rosterError('Unexpected slot state.');
            foreach($history->get($p->id,collect()) as $h){
                $before=json_decode($h->before_values,true,512,JSON_THROW_ON_ERROR);$after=json_decode($h->after_values,true,512,JSON_THROW_ON_ERROR);
                if($h->kind!=='correction'||(int)$h->revision_number!==++$revision||(int)$h->previous_occupant_version!==1||(int)$h->new_occupant_version!==1||!is_array($before)||!is_array($after)||!$this->sameValues($before,$expected)||array_diff_key($expected,$after)||array_diff_key($after,$expected)||$after['role']!==$expected['role']||$after['role_detail']!==$expected['role_detail']||array_intersect_key($after,array_flip(['education_level','program','year_level']))!==array_intersect_key($expected,array_flip(['education_level','program','year_level'])))$this->rosterError('Correction history cannot be verified.');
                $expected=$after;
            }
            $p->revision_number=$revision;
            if(!$this->sameValues($expected,$this->memberValues($p))||$p->normalized_name!==IndividualRegistration::normalize($p->full_name)||$p->email!==$expected['email'])$this->rosterError('Roster no longer matches original evidence and verified correction history.');
        }
        return $saved;
    }

    private function ensureNoExternalDuplicate(object $r,string $name,?string $email): void
    {
        if($email&&DB::table('registrations as r')->join('participants as p','p.registration_id','=','r.id')->where('r.congress_edition_id',$r->congress_edition_id)->where('r.id','<>',$r->id)->whereIn('r.status',['pending','on_hold','approved'])->where('p.status','active')->whereRaw('lower(btrim(p.email)) = ?',[$email])->exists())$this->rosterError('This email is already used in another registration.');
        $duplicate=DB::table('registrations as r')->join('participants as p','p.registration_id','=','r.id')->where('r.congress_edition_id',$r->congress_edition_id)->where('r.id','<>',$r->id)->whereIn('r.status',['pending','on_hold','approved'])->where('p.status','active')->where('p.normalized_name',IndividualRegistration::normalize($name));
        if($email)$duplicate->where(fn($q)=>$q->whereRaw('lower(p.email) = ?',[$email])->orWhere(fn($q)=>$q->whereNull('p.email')->where('r.institution_id',$r->institution_id)));
        else $duplicate->where('r.institution_id',$r->institution_id);
        if($duplicate->exists())$this->rosterError('Possible duplicate in another registration. Resolve the existing record before proceeding.');
    }

    public function retryBulkVerification(Request $request,int $participant)
    {
        $v=$request->validate(['reason'=>'required|string|min:5|max:500']);
        DB::transaction(function()use($request,$participant,$v){
            $actor=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($actor,403);
            $e=$this->edition($request,true);abort_unless($e&&$request->user()->can('mritcong.registration.manage',$e->id),403);
            $r=DB::table('registrations')->where('congress_edition_id',$e->id)->where('kind','bulk')->whereIn('id',DB::table('participants')->where('id',$participant)->select('registration_id'))->lockForUpdate()->first();abort_unless($r,404);
            $p=DB::table('participants')->where('registration_id',$r->id)->where('id',$participant)->lockForUpdate()->first();abort_unless($p,404);
            abort_unless(app(\App\Services\BulkMemberVerification::class)->invite($r,$p,(int)$actor->id,true),409,'Verification cannot be resent now. Check the pending or uncertain delivery and try again later.');
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_user_id'=>$actor->id,'actor_type'=>'personnel','actor_role'=>'registration_committee','module'=>'registration','action'=>'participant.bulk_verification_resent','subject_type'=>'participant','subject_id'=>(string)$p->id,'result'=>'success','reason'=>trim($v['reason']),'occurred_at'=>now()]);
        },3);
        \App\Services\WorkspaceNotice::success('Verification invitation queued.');
        return back(303);
    }

    public function retryTicketEmail(Request $request,int $participant)
    {
        $v=$request->validate(['reason'=>'required|string|max:500','confirmed'=>'required|accepted']);
        $reason=trim($v['reason']);
        if($reason==='') throw ValidationException::withMessages(['reason'=>'Enter the reason for sending the confirmation email.']);
        DB::transaction(function()use($request,$participant,$reason){
            $actor=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();abort_unless($actor,403);
            $edition=$this->edition($request,true);abort_unless($edition,404);
            // Administrator may view reports but only assigned registration personnel manage attendees.
            abort_unless($request->user()->can('mritcong.registration.manage',$edition->id),403);
            $registration=DB::table('registrations as r')->join('participants as p','p.registration_id','=','r.id')
                ->where('p.id',$participant)->where('r.congress_edition_id',$edition->id)->select('r.*')->first();
            abort_unless($registration,404);
            $r=DB::table('registrations')->where('id',$registration->id)->where('congress_edition_id',$edition->id)->lockForUpdate()->first();abort_unless($r,404);
            $member=DB::table('participants')->where('id',$participant)->where('registration_id',$r->id)->lockForUpdate()->first();abort_unless($member,404);
            app(\App\Services\CongressDelivery::class)->retryAttendeeTicket($edition,$r,$member,(int)$actor->id,$reason);
        },3);
        \App\Services\WorkspaceNotice::success('Confirmation email queued. Check its delivery status.');
        return back(303);
    }

    /** Explicit first-time personal ticket for a legacy group-only approved bulk attendee. */
    public function issueMissingPersonalTicket(Request $request,int $participant)
    {
        $v=$request->validate(['expected_occupant_version'=>'required|integer|min:1','reason'=>'required|string|min:10|max:500','confirmed'=>'required|accepted']);
        $reason=trim($v['reason']);abort_unless(mb_strlen($reason)>=10,422,'Enter the verified reason.');
        DB::transaction(function()use($request,$participant,$v,$reason){
            $actor=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();abort_unless($actor,403);
            $e=$this->edition($request,true);abort_unless($e&&$request->user()->can('mritcong.registration.manage',$e->id),403);
            abort_unless($e->congress_date&&now('Asia/Manila')->toDateString()<=$e->congress_date,409,'Personal ticket issuance is closed for this congress.');
            $r=DB::table('registrations')->where('congress_edition_id',$e->id)->where('kind','bulk')->where('status','approved')->whereIn('id',DB::table('participants')->where('id',$participant)->select('registration_id'))->lockForUpdate()->first();abort_unless($r,404);
            $p=DB::table('participants')->where('id',$participant)->where('registration_id',$r->id)->where('status','active')->lockForUpdate()->first();abort_unless($p,404);
            abort_unless((int)$p->occupant_version===(int)$v['expected_occupant_version'],409,'Attendee changed. Reload before issuing.');
            abort_unless(DB::table('attendee_identities')->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version)->exists(),409,'No approved attendee identity.');
            abort_unless(DB::table('qr_credentials')->where('registration_id',$r->id)->where('kind','bulk')->whereNull('participant_id')->whereNull('revoked_at')->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->exists(),409,'No active group ticket.');
            // Never reinstate a previously revoked or expired credential through this action.
            abort_if(DB::table('qr_credentials')->where('participant_id',$p->id)->exists(),409,'A personal ticket was already issued. Review its history.');
            $id=app(\App\Services\IndividualAttendance::class)->issuePersonal($r,$p,(int)$actor->id);
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_user_id'=>$actor->id,'actor_type'=>'personnel','actor_role'=>$actor->account_type==='super_admin'?'super_admin':'registration_committee','module'=>'registration','action'=>'participant.personal_ticket_issued','subject_type'=>'participant','subject_id'=>(string)$p->id,'result'=>'success','reason'=>$reason,'metadata'=>json_encode(['qr_credential_id'=>$id,'occupant_version'=>$p->occupant_version],JSON_THROW_ON_ERROR),'occurred_at'=>now()]);
        },3);
        \App\Services\WorkspaceNotice::success('Personal QR issued. Send the confirmation separately if eligible.');
        return back(303);
    }

    /** Same-person correction only; preserve submission, occupant identity, price and QR. */
    public function correctApprovedProfile(Request $request,int $participant)
    {
        $v=$request->validate(['full_name'=>'required|string|max:255',
            'contact_number'=>['required','string','max:40','regex:/^[+0-9(). -]{7,40}$/D'],
            'role_detail'=>'nullable|string|max:255','education_level'=>'nullable|string|max:32','program'=>'nullable|string|max:255','year_level'=>'nullable|string|max:32',
            'expected_occupant_version'=>'required|integer|min:1','expected_revision'=>'required|integer|min:0','reason'=>'required|string|max:1000','confirmed'=>'required|accepted']);
        $name=trim($v['full_name']);$phone=trim($v['contact_number']);$detail=trim((string)($v['role_detail']??''));
        if($name===''||preg_match('/^[=+@-]|[\x00-\x1f\x7f]/u',$name)||!\App\Services\WorkflowInput::contactNumber($phone)||trim($v['reason'])==='')$this->rosterError('Enter valid corrected details and a verified evidence reference.');
        DB::transaction(function()use($request,$participant,$v,$name,$phone,$detail){
            $actor=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();abort_unless($actor,403);
            $e=$this->edition($request,true);abort_unless($e&&$request->user()->can('mritcong.registration.manage',$e->id),403);
            $r=DB::table('registrations')->where('congress_edition_id',$e->id)->where('status','approved')->whereIn('id',DB::table('participants')->where('id',$participant)->select('registration_id'))->lockForUpdate()->first();abort_unless($r,404);
            $p=DB::table('participants')->where('id',$participant)->where('registration_id',$r->id)->where('status','active')->lockForUpdate()->first();abort_unless($p,404);
            $revision=(int)DB::table('participant_revisions')->where('participant_id',$p->id)->max('revision_number');
            abort_unless((int)$p->occupant_version===(int)$v['expected_occupant_version']&&$revision===(int)$v['expected_revision'],409,'Attendee details changed. Reload this page.');
            // The email, role, slot and fee are not editable in this flow. Outstanding
            // delivery or dependent records require review before identity details change.
            abort_if(DB::table('evaluation_submissions')->where('participant_id',$p->id)->exists()||DB::table('certificates')->where('participant_id',$p->id)->exists()||DB::table('competition_members')->where('participant_id',$p->id)->whereNull('removed_at')->exists(),409,'This attendee has evaluation, certificate or competition records. Use the applicable review process.');
            abort_if(DB::table('email_messages')->where('registration_id',$r->id)->where(fn($q)=>$q->where('participant_id',$p->id)->orWhere(fn($q)=>$q->whereNull('participant_id')->where('recipient_type','individual')))->whereIn('status',['pending','retry_wait','sending','uncertain'])->exists(),409,'Resolve outstanding confirmation delivery before changing attendee details.');
            if($p->role==='other'&&$detail==='')$this->rosterError('Describe the attendee role.');
            $education=\App\Services\ParticipantDetails::normalize(array_replace($v,['role'=>$p->role,'role_detail'=>$detail]));
            $before=$this->memberValues($p);
            $after=array_replace($before,['full_name'=>$name,'contact_number'=>$phone,'role_detail'=>$detail?:null],$education);
            $after=array_filter($after,fn($value,$key)=>!in_array($key,['education_level','program','year_level'],true)||$value!==null,ARRAY_FILTER_USE_BOTH);
            if($this->sameValues($before,$after))$this->rosterError('No details changed.');
            $this->ensureNoExternalDuplicate($r,$name,$p->email);
            $now=now();
            DB::table('participant_revisions')->insert(['participant_id'=>$p->id,'registration_id'=>$r->id,'revision_number'=>$revision+1,'kind'=>'correction','previous_occupant_version'=>$p->occupant_version,'new_occupant_version'=>$p->occupant_version,'before_values'=>json_encode($before,JSON_THROW_ON_ERROR),'after_values'=>json_encode($after,JSON_THROW_ON_ERROR),'reason'=>trim($v['reason']),'changed_by'=>$actor->id,'occurred_at'=>$now]);
            DB::table('participants')->where('id',$p->id)->update(['full_name'=>$name,'normalized_name'=>IndividualRegistration::normalize($name),'contact_number'=>$phone,'role_detail'=>$detail?:null,'updated_at'=>$now]+$education);
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_user_id'=>$actor->id,'actor_type'=>'personnel','actor_role'=>$actor->account_type==='super_admin'?'super_admin':'registration_committee','module'=>'registration','action'=>'participant.approved_profile_corrected','subject_type'=>'participant','subject_id'=>(string)$p->id,'result'=>'success','reason'=>'Same-person correction documented in restricted participant history.','metadata'=>json_encode(['registration_id'=>$r->id,'revision_number'=>$revision+1,'occupant_version'=>$p->occupant_version],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        },3);
        \App\Services\WorkspaceNotice::success('Attendee details corrected. The existing attendee ID and QR were kept.');
        return back(303);
    }

    public function correctParticipant(Request $request,int $registration,int $participant)
    {
        $v=$request->validate(['full_name'=>'required|string|max:255','email'=>'required|email:rfc|max:254','contact_number'=>['present','nullable','string','max:40','regex:/^[+0-9(). -]{7,40}$/D'],'expected_revision'=>'required|integer|min:0','reason'=>'required|string|max:1000','confirmed'=>'required|accepted']);
        $name=trim($v['full_name']);$email=isset($v['email'])?mb_strtolower(trim($v['email'])):null;$phone=$v['contact_number']??null;
        if($name===''||preg_match('/^[=+@-]|[\x00-\x1f\x7f]/u',$name)||($email&&preg_match('/^[=+@-]/',$email))||($phone&&!\App\Services\WorkflowInput::contactNumber($phone))||trim($v['reason'])==='')$this->rosterError('Enter valid corrected details and the verified evidence reference.');
        DB::transaction(function()use($request,$registration,$participant,$v,$name,$email,$phone){
            $actor=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();abort_unless($actor,403);
            $e=$this->edition($request,true);abort_unless($e,404);
            abort_unless($request->user()->can('mritcong.registration.manage',$e->id),403);
            $r=DB::table('registrations')->where('id',$registration)->where('congress_edition_id',$e->id)->where('kind','bulk')->lockForUpdate()->first();abort_unless($r,404);
            if(!in_array($r->status,['pending','on_hold'],true)||DB::table('qr_credentials')->where('registration_id',$r->id)->exists())$this->rosterError('Only unapproved bulk registrations without issued credentials can be corrected here.');
            $p=$this->verifiedRoster($r)->firstWhere('id',$participant);abort_unless($p,404);
            $revision=(int)DB::table('participant_revisions')->where('participant_id',$p->id)->max('revision_number');
            if($revision!==(int)$v['expected_revision'])$this->rosterError('This attendee changed. Reload the roster before editing.');
            $before=$this->memberValues($p);$after=array_replace($before,['full_name'=>$name,'email'=>$email,'contact_number'=>$phone]);
            if($before===$after)$this->rosterError('No details changed.');
            if(DB::table('participants')->where('registration_id',$r->id)->where('status','active')->where('id','<>',$p->id)->whereRaw('lower(btrim(email)) = ?',[$email])->exists())$this->rosterError('This email is already used by another attendee in this roster.');
            $this->ensureNoExternalDuplicate($r,$name,$email);
            $now=now();
            DB::table('participant_revisions')->insert(['participant_id'=>$p->id,'registration_id'=>$r->id,'revision_number'=>$revision+1,'kind'=>'correction','previous_occupant_version'=>$p->occupant_version,'new_occupant_version'=>$p->occupant_version,'before_values'=>json_encode($before,JSON_THROW_ON_ERROR),'after_values'=>json_encode($after,JSON_THROW_ON_ERROR),'reason'=>trim($v['reason']),'changed_by'=>$actor->id,'occurred_at'=>$now]);
            DB::table('participants')->where('id',$p->id)->update(['full_name'=>$name,'normalized_name'=>IndividualRegistration::normalize($name),'email'=>$email,'contact_number'=>$phone,'updated_at'=>$now]);
            if($p->bulk_verification_required && $p->email!==$email){
                \App\Services\BulkMemberVerification::cancelPending((int)$p->id);
                app(\App\Services\BulkMemberVerification::class)->invite($r,DB::table('participants')->where('id',$p->id)->sole(),(int)$actor->id);
            }
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_user_id'=>$actor->id,'actor_type'=>'personnel','actor_role'=>$actor->account_type==='super_admin'?'super_admin':'registration_committee','module'=>'registration','action'=>'participant.corrected','subject_type'=>'participant','subject_id'=>(string)$p->id,'result'=>'success','reason'=>'Verified correction recorded in restricted participant history.','metadata'=>json_encode(['registration_id'=>$r->id,'revision_number'=>$revision+1],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        });
        \App\Services\WorkspaceNotice::success('Attendee details corrected.');
        return back(303);
    }

    // Staff-mediated attendee substitution. The permanent slot and fee never change.
    private function substitutionContext(object $e): ?array
    {
        $s=DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->first();
        if(!$e->congress_date || !$s || !($s->bulk_substitution_enabled || $s->individual_substitution_enabled) || blank($s->substitution_policy) || blank($s->no_refund_policy) || now('Asia/Manila')->toDateString()>$e->congress_date)return null;
        $automatic=(json_decode($s->email_options??'{}',true)['automatic_readiness']??false)===true;
        if(!$automatic && (!$s->substitution_closes_at || now()->gte(\Carbon\CarbonImmutable::parse($s->substitution_closes_at))))return null;
        if($automatic)$s->substitution_closes_at=null;
        $policies=[];
        foreach(['participant','representative'] as $audience){
            $p=app(\App\Services\RegistrationPrivacy::class)->resolve($e->id,$audience);
            if(!$p && $audience==='representative' && !$s->bulk_substitution_enabled) { $policies[$audience]=$policies['participant']; continue; }
            if(!$p)return null;
            $policies[$audience]=['id'=>$p->id,'hash'=>$p->content_hash,'content'=>$p->content];
        }
        if($automatic){
            $notice=app(\App\Services\RegistrationPrivacy::class)->unified();
            if(!app(\App\Services\RegistrationPrivacy::class)->valid($notice))return null;
            $s->substitution_policy=$notice->content;$s->no_refund_policy=$notice->content;
        }
        $revision=hash('sha256',json_encode([$s->id,$s->individual_substitution_enabled,$s->bulk_substitution_enabled,$s->substitution_closes_at,$s->substitution_policy,$s->no_refund_policy,$policies],JSON_THROW_ON_ERROR));
        return ['individual'=>(bool)$s->individual_substitution_enabled,'bulk'=>(bool)$s->bulk_substitution_enabled,'revision'=>$revision,'setting_id'=>$s->id,'cutoff'=>$s->substitution_closes_at,'policy'=>$s->substitution_policy,'refund'=>$s->no_refund_policy,'privacy'=>$policies];
    }

    public function substitute(Request $request,int $registration)
    {
        $v=$request->validate(['policy_revision'=>'required|string|size:64','reason'=>'required|string|max:1000','authority_evidence'=>'required|string|max:1000','privacy_evidence'=>'required|string|max:1000','confirmed'=>'required|accepted','replacements'=>'required|array|min:1|max:50','replacements.*.id'=>'required|integer|distinct|min:1','replacements.*.version'=>'required|integer|min:1','replacements.*.revision'=>'required|integer|min:0','replacements.*.full_name'=>'required|string|max:255','replacements.*.email'=>'required|email:rfc|max:254','replacements.*.contact_number'=>['required','string','max:40','regex:/^[+0-9(). -]{7,40}$/D'],'replacements.*.role_detail'=>'nullable|string|max:255','replacements.*.education_level'=>'nullable|string|max:32','replacements.*.program'=>'nullable|string|max:255','replacements.*.year_level'=>'nullable|string|max:32']);
        DB::transaction(function()use($request,$registration,$v){
            $actor=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();abort_unless($actor,403);
            $e=$this->edition($request,true);abort_unless($e&&$request->user()->can('mritcong.registration.manage',$e->id),403);
            $c=$this->substitutionContext($e);
            if(!$c || !hash_equals($c['revision'],$v['policy_revision']))$this->rosterError('Substitution is closed or the current policies changed. Reload and verify the current policies.');
            foreach(['reason','authority_evidence','privacy_evidence'] as $field)if(trim($v[$field])==='')$this->rosterError('Document the reason, representative authorization and privacy/policy acknowledgment evidence.');
            $r=DB::table('registrations')->where('id',$registration)->where('congress_edition_id',$e->id)->whereIn('kind',['individual','bulk'])->lockForUpdate()->first();abort_unless($r,404);
            $individual=$r->kind==='individual';
            if($r->status!=='approved'||!$c[$r->kind]||(!$individual&&!$r->representative_is_authorized))$this->rosterError('Replacement is not available for this registration.');
            if($individual && (count($v['replacements'])!==1 || $r->source!=='public' || !empty(json_decode($r->additional_fields??'{}',true)['custom_answers'])))$this->rosterError('Only one public individual attendee without custom registration answers can be replaced here.');
            $members=DB::table('participants')->where('registration_id',$r->id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $ids=array_column($v['replacements'],'id');$plans=[];$names=[];
            // Do not introduce a repeated name, even when another selected slot is being replaced.
            foreach($members as $m)if($m->status==='active')$names[]=$m->normalized_name;
            foreach($v['replacements'] as $item){
                $p=$members->get($item['id']);
                if(!$p||$p->status!=='active'||(int)$p->occupant_version!==(int)$item['version'])$this->rosterError('A selected slot changed or is not eligible. Reload the roster.');
                $revision=(int)DB::table('participant_revisions')->where('participant_id',$p->id)->max('revision_number');
                if($revision!==(int)$item['revision'])$this->rosterError('A selected slot has a newer revision. Reload the roster.');
                if(DB::table('attendance_records')->where('participant_id',$p->id)->whereNull('voided_at')->exists() || DB::table('evaluation_submissions')->where('participant_id',$p->id)->exists() || DB::table('certificates')->where('participant_id',$p->id)->exists() || DB::table('competition_members')->where('participant_id',$p->id)->whereNull('removed_at')->exists())$this->rosterError('A selected slot has attendance, evaluation, certificate or competition history requiring separate review. No replacements were applied.');
                if(DB::table('email_messages')->where(fn($q)=>$q->where('participant_id',$p->id)->orWhere(fn($q)=>$q->where('registration_id',$r->id)->whereNull('participant_id')->where('recipient_type','individual')))->whereIn('status',['pending','retry_wait','sending','uncertain'])->where(fn($q)=>$q->where('kind','<>','bulk_member_verification')->orWhere('status','<>','pending'))->exists())$this->rosterError('Resolve outstanding personal email delivery before replacing this attendee.');
                if(!empty($p->additional_fields))$this->rosterError('Custom participant data requires separate review.');
                $name=trim($item['full_name']);$email=isset($item['email'])?mb_strtolower(trim($item['email'])):null;$phone=$item['contact_number']??null;$normalized=IndividualRegistration::normalize($name);
                if($name===''||preg_match('/^[=+@-]|[\x00-\x1f\x7f]/u',$name)||($email&&preg_match('/^[=+@-]/',$email))||($phone&&!\App\Services\WorkflowInput::contactNumber($phone))||in_array($normalized,$names,true))$this->rosterError('Enter a distinct new attendee with valid details. Same-person corrections and repeated names require separate review.');
                if(!$individual&&!$email)$this->rosterError('A personal email is required for every bulk replacement.');
                if($email&&DB::table('participants')->where('registration_id',$r->id)->where('status','active')->whereRaw('lower(email) = ?',[$email])->exists())$this->rosterError('Replacement email already belongs to an existing roster record.');
                foreach($plans as $plan)if($email&&$plan['after']['email']===$email)$this->rosterError('Replacement emails must be distinct when provided.');
                $this->ensureNoExternalDuplicate($r,$name,$email);$names[]=$normalized;
                $proof=null;
                if($individual){
                    // The new holder must complete the existing public tracking OTP using this exact original reference.
                    // Bind it to the current participant notice, email, edition and a fresh verification after the last revision.
                    $policy=$c['privacy']['participant'];
                    $policyRevision=hash('sha256',implode('|',['tracking',$e->id,$policy['id'],$policy['hash']]));
                    $proofRevision=hash('sha256',$policyRevision.'|'.$r->reference_code.'|'.$email);
                    $proof=DB::table('registration_email_verifications')->where('congress_edition_id',$e->id)->where('kind','tracking')->where('email',$email)->where('revision',$proofRevision)->where('tracking_policy_id',$policy['id'])->where('verified_at','>=',now()->subMinutes(10))->where('verified_at','>=',$p->updated_at)->where('verified_at','<=',now())->orderByDesc('verified_at')->first();
                    if(!$proof || DB::table('participant_revisions')->where('participant_id',$p->id)->where('reason','like','%Verified tracking proof: '.$proof->ticket_key.'%')->exists())$this->rosterError('Ask the new attendee to verify their own email using the original registration reference on Track registration within the last 10 minutes. A no-match result before replacement is normal.');
                }
                $detail=trim((string)($item['role_detail']??''));
                $education=\App\Services\ParticipantDetails::normalize(array_replace($item,['role'=>$p->role,'role_detail'=>$detail]),true,'roster','Replacement '.$name.': ');
                $before=$this->memberValues($p);$after=array_replace($before,['full_name'=>$name,'email'=>$email,'contact_number'=>$phone,'role_detail'=>$detail?:null],$education);
                $plans[]=['p'=>$p,'revision'=>$revision,'before'=>$before,'after'=>$after,'normalized'=>$normalized,'proof'=>$proof];
            }
            $batch=(string)Str::uuid();$now=now();
            foreach($plans as $plan){
                $p=$plan['p'];$next=(int)$p->occupant_version+1;
                \App\Services\BulkMemberVerification::cancelPending((int)$p->id);
                DB::table('participant_access_credentials')->where('participant_id',$p->id)->whereNull('revoked_at')->update(['revoked_at'=>$now,'revoked_by'=>$actor->id,'revocation_reason'=>'Attendee substitution']);
                DB::table('participant_revisions')->insert(['participant_id'=>$p->id,'registration_id'=>$r->id,'revision_number'=>$plan['revision']+1,'kind'=>'replacement','previous_occupant_version'=>$p->occupant_version,'new_occupant_version'=>$next,'before_values'=>json_encode($plan['before'],JSON_THROW_ON_ERROR),'after_values'=>json_encode($plan['after'],JSON_THROW_ON_ERROR),'reason'=>trim($v['reason'])."\nAuthority evidence: ".trim($v['authority_evidence'])."\nPrivacy and policy evidence: ".trim($v['privacy_evidence']).($individual?"\nVerified tracking proof: ".$plan['proof']->ticket_key:''),'changed_by'=>$actor->id,'batch_id'=>$batch,'occurred_at'=>$now]);
                DB::table('participants')->where('id',$p->id)->update($plan['after']+['normalized_name'=>$plan['normalized'],'occupant_version'=>$next,'bulk_verification_required'=>!$individual,'updated_at'=>$now]);
                DB::table('qr_credentials')->where('participant_id',$p->id)->whereNull('revoked_at')->update(['revoked_at'=>$now,'revoked_by'=>$actor->id,'revocation_reason'=>'Attendee replacement']);
                $member=DB::table('participants')->where('id',$p->id)->sole();
                $attendance=app(\App\Services\IndividualAttendance::class);
                if($individual){
                    // Change the registration contact and occupant atomically; retain immutable original verification and payment history.
                    DB::table('registrations')->where('id',$r->id)->update(['contact_name'=>$member->full_name,'contact_email'=>$member->email,'contact_number'=>$member->contact_number,'updated_at'=>$now]);
                    $r=DB::table('registrations')->where('id',$r->id)->sole();
                    $attendance->issue($r,(int)$actor->id);
                    if(app(\App\Services\CongressDelivery::class)->ready() && DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->value('approval_email_enabled'))app(\App\Services\CongressDelivery::class)->ticket($r,(int)$actor->id);
                }else{
                    app(\App\Services\BulkMemberVerification::class)->invite($r,$member,(int)$actor->id);
                }
            }
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_user_id'=>$actor->id,'actor_type'=>'personnel','actor_role'=>$actor->account_type==='super_admin'?'super_admin':'registration_committee','module'=>'registration','action'=>$individual?'participant.individual_replaced':'participant.batch_replaced','subject_type'=>'registration','subject_id'=>(string)$r->id,'result'=>'success','reason'=>'Verified substitution evidence recorded in restricted participant history.','metadata'=>json_encode(['batch_id'=>$batch,'participant_ids'=>$ids,'setting_id'=>$c['setting_id'],'policy_revision'=>$c['revision'],'participant_notice_id'=>$c['privacy']['participant']['id'],'representative_notice_id'=>$c['privacy']['representative']['id']],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        },3);
        \App\Services\WorkspaceNotice::success('Attendee replacement saved.');
        return back(303);
    }

    public function correctionHistory(Request $request,int $registration,int $participant)
    {
        $e=$this->edition($request);abort_unless($e,404);
        $p=DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')->where('r.id',$registration)->where('r.congress_edition_id',$e->id)->where('p.id',$participant)->first(['p.id']);abort_unless($p,404);
        $v=$request->validate(['before'=>'nullable|integer|min:1']);
        $rows=DB::table('participant_revisions')->where('registration_id',$registration)->where('participant_id',$participant)->when(isset($v['before']),fn($q)=>$q->where('revision_number','<',$v['before']))->orderByDesc('revision_number')->limit(26)->get(['revision_number','kind','before_values','after_values','reason','changed_by','occurred_at',DB::raw('(SELECT ai.attendee_code FROM attendee_identities ai WHERE ai.participant_id=participant_revisions.participant_id AND ai.occupant_version=participant_revisions.previous_occupant_version) AS previous_attendee_id'),DB::raw('(SELECT ai.attendee_code FROM attendee_identities ai WHERE ai.participant_id=participant_revisions.participant_id AND ai.occupant_version=participant_revisions.new_occupant_version) AS new_attendee_id')]);
        $more=$rows->count()>25;$items=$rows->take(25)->values()->map(function($h){$h->before_values=json_decode($h->before_values,true,512,JSON_THROW_ON_ERROR);$h->after_values=json_decode($h->after_values,true,512,JSON_THROW_ON_ERROR);return $h;});
        return response()->json(['items'=>$items,'next_before'=>$more?(int)$items->last()->revision_number:null])->header('Cache-Control','private, no-store');
    }

    public function rosterFile(Request $request,int $registration)
    {
        $e=$this->edition($request);abort_unless($e,404);
        $f=DB::table('registration_files as f')->join('registrations as r','r.id','=','f.registration_id')->where('r.congress_edition_id',$e->id)->where('r.id',$registration)->where('f.kind','roster')->first(['f.storage_path','f.disk','f.sha256']);
        abort_unless($f&&$f->disk==='local'&&preg_match('/\Aregistration-rosters\/[a-f0-9-]{36}\.(csv|tsv|txt|xlsx|ods)\z/D',$f->storage_path)&&Storage::disk('local')->exists($f->storage_path),404);
        return Storage::disk('local')->download($f->storage_path,'original-roster.'.pathinfo($f->storage_path,PATHINFO_EXTENSION),['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function receipt(Request $request, int $registration, int $file)
    {
        $e=$this->edition($request);
        abort_unless($e,404);
        $row=DB::table('registration_files as f')->join('registrations as r','r.id','=','f.registration_id')
            ->where('r.congress_edition_id',$e->id)->where('r.id',$registration)->where('f.id',$file)
            ->whereIn('f.kind',['receipt','internal_evidence'])->first(['f.kind','f.disk','f.storage_path','f.mime_type','f.sha256']);
        abort_unless($row && $row->disk==='local' && preg_match($row->kind==='internal_evidence'?'/\Aregistration-internal-evidence\/[a-f0-9-]{36}\.pdf\z/D':'/\Aregistration-receipts\/[a-f0-9-]{36}\.(pdf|png|jpg|gif|bmp|webp|avif|tif|heic)\z/D',$row->storage_path)
            && Storage::disk('local')->exists($row->storage_path),404);
        if($request->boolean('preview') && $row->kind==='receipt' && in_array($row->mime_type,['image/png','image/jpeg','image/gif','image/bmp','image/webp','image/avif','image/tiff','image/heic','application/pdf'],true)) {
            $bytes=Storage::disk('local')->get($row->storage_path);
            abort_unless(is_string($bytes) && hash_equals($row->sha256,hash('sha256',$bytes)),409);
            $mime=$row->mime_type;
            if($mime==='application/pdf'){
                try {$bytes=\App\Services\CertificatePdf::pdfArtwork($bytes);$mime='image/jpeg';}
                catch(\InvalidArgumentException $ex){abort(422,'PDF preview unavailable. Download the original receipt.');}
            }
            if(!in_array($mime,['image/png','image/jpeg'],true)){ $bytes=\App\Services\RasterUploads::preview($bytes);$mime='image/png'; }
            return response($bytes,200,['Content-Type'=>$mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Content-Disposition'=>'inline','Content-Security-Policy'=>"default-src 'none'; sandbox"]);
        }
        return Storage::disk('local')->download($row->storage_path,($row->kind==='internal_evidence'?'signed-evidence.':'receipt.').pathinfo($row->storage_path,PATHINFO_EXTENSION),
            ['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function review(Request $request, int $registration)
    {
        $v=$request->validate(['decision'=>'required|in:approved,rejected,on_hold','claim_id'=>'nullable|integer','reason'=>'required_unless:decision,approved|nullable|string|max:1000',
            'verified_reference'=>'nullable|string|max:255',
            'verified_amount'=>['nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],
            'verified_paid_at'=>'nullable|date_format:Y-m-d\TH:i',
            'confirmed'=>'exclude_unless:decision,approved|required|accepted','distinct_people_confirmed'=>'nullable|boolean','duplicate_evidence'=>'nullable|string|max:1000','roster_review_version'=>'nullable|string|size:64','internal_evidence_confirmed'=>'nullable|boolean']);
        if ($v['decision']==='approved' && blank($v['reason']??null)) $v['reason']='Approval confirmed by authorized personnel.';
        DB::transaction(function()use($request,$registration,$v){
            $actor=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($actor,403);
            $e=$this->edition($request,true); abort_unless($e,404);
            abort_unless($request->user()->can('mritcong.registration.manage',$e->id)||$request->user()->can('mritcong.finance.reconcile',$e->id),403);
            $r=DB::table('registrations')->where('id',$registration)->where('congress_edition_id',$e->id)->lockForUpdate()->first();
            abort_unless($r,404);
            $free=(int)$r->amount_due_centavos===0 && (int)$r->unit_fee_centavos===0;
            $c=DB::table('payment_claims')->where('id',$v['claim_id']??null)->where('registration_id',$r->id)->lockForUpdate()->first();
            if ($free) abort_unless($request->user()->can('mritcong.registration.manage',$e->id),403);
            if (($free ? (filled($v['claim_id']??null) || DB::table('payment_claims')->where('registration_id',$r->id)->exists()) : (!$c || !in_array($c->status,['pending','on_hold'],true))) || !in_array($r->status,['pending','on_hold'],true))
                throw ValidationException::withMessages(['decision'=>'This registration has already been reviewed. Reload the list.']);
            $setting=DB::table('edition_settings')->where('id',$r->edition_setting_id)->first();
            $now=now(); $decision=$v['decision']; $duplicateNames=[];
            if ($decision==='approved') {
                if (in_array($r->source,['internal','walk_in'],true)) {
                    if (!$request->boolean('internal_evidence_confirmed')) throw ValidationException::withMessages(['internal_evidence_confirmed'=>'Review the documented authorization and signed agreements before approval.']);
                    $evidence=DB::table('registration_files')->where('registration_id',$r->id)->where('kind','internal_evidence')->first();
                    if (!$evidence || $evidence->disk!=='local' || !Storage::disk('local')->exists($evidence->storage_path) || !hash_equals($evidence->sha256,hash('sha256',Storage::disk('local')->get($evidence->storage_path))) || DB::table('registration_policy_acknowledgments')->where('registration_id',$r->id)->where('method','documented')->where('evidence_file_id',$evidence->id)->count()!==2 || !DB::table('privacy_acknowledgments')->where('subject_reference',$r->public_id)->where('context','internal_registration')->where('method','documented')->where('evidence_path',$evidence->storage_path)->exists()) throw ValidationException::withMessages(['decision'=>'Documented internal registration evidence is missing or changed.']);
                }
                if ($r->kind==='bulk') {
                    $saved=$this->verifiedRoster($r);
                    $duplicateNames=\App\Services\BulkRoster::duplicateNames($saved);
                    if($duplicateNames && (!$request->user()->can('mritcong.registration.manage',$e->id) || !$request->boolean('distinct_people_confirmed') || trim((string)($v['duplicate_evidence']??''))===''))
                        throw ValidationException::withMessages(['distinct_people_confirmed'=>'Repeated names require Registration Committee verification of distinct people and a documented evidence reference.']);
                    if($duplicateNames && !hash_equals($this->rosterVersion($saved),(string)($v['roster_review_version']??'')))$this->rosterError('Roster changed or was not reviewed. Reload and verify the repeated names before approval.');
                    $emails=[];foreach($saved as $member){
                        $email=\App\Services\RegistrationEmailVerification::normalize((string)$member->email);
                        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||isset($emails[$email]))$this->rosterError('Every attendee must have a valid, unique personal email before approval. Correct the roster first.');
                        $emails[$email]=true;$this->ensureNoExternalDuplicate($r,$member->full_name,$email);
                    }
                }

                if($r->kind==='individual'){
                    $member=DB::table('participants')->where('registration_id',$r->id)->where('status','active')->sole();
                    $email=\App\Services\RegistrationEmailVerification::normalize((string)$member->email);
                    if(!filter_var($email,FILTER_VALIDATE_EMAIL))$this->rosterError('The attendee needs a valid personal email before approval.');
                    $this->ensureNoExternalDuplicate($r,$member->full_name,$email);
                }
                $current=DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->first();
                if (!$current || ($current->approval_email_enabled && !app(\App\Services\CongressDelivery::class)->ready()))
                    throw ValidationException::withMessages(['decision'=>'Automatic approval email is enabled but delivery is not ready. Restore email delivery before reviewing.']);
                if (!$free) {
                $request->validate(['verified_reference'=>'required|string|max:255','verified_amount'=>['required','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],'verified_paid_at'=>'required|date_format:Y-m-d\TH:i']);
                $method=DB::table('edition_payment_methods')->where('id',$c->edition_payment_method_id)->where('edition_setting_id',$r->edition_setting_id)->first();
                $file=DB::table('registration_files')->where('id',$c->receipt_file_id)->where('registration_id',$r->id)->first();
                if (!$method || !$file || $file->disk!=='local' || !Storage::disk('local')->exists($file->storage_path)
                    || !hash_equals($file->sha256,hash('sha256',Storage::disk('local')->get($file->storage_path))))
                    throw ValidationException::withMessages(['decision'=>'The original payment evidence is unavailable or changed.']);
                if(DB::table('competition_submissions as f')->join('competition_payment_claims as c','c.receipt_submission_id','=','f.id')->where('c.status','verified')->where('f.sha256',$file->sha256)->exists())throw ValidationException::withMessages(['verified_reference'=>'This receipt is already used by a verified competition payment.']);
                $ref=IndividualRegistration::reference($v['verified_reference']);
                $amount=IndividualRegistration::centavos($v['verified_amount']);
                $paid=\Carbon\CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$v['verified_paid_at'],'Asia/Manila')->utc();
                if ($ref==='' || $amount < (int)$r->amount_due_centavos || $paid->gt($now))
                    throw ValidationException::withMessages(['verified_amount'=>'Verify the correct reference, sufficient amount and actual payment date.']);
                $fingerprint=\App\Services\PaymentMethods::fingerprint($method);
                if (DB::table('payment_transactions')->where('account_fingerprint',$fingerprint)->where('normalized_reference',$ref)->exists())
                    throw ValidationException::withMessages(['verified_reference'=>'This verified payment reference is already recorded. Do not approve it twice.']);
                $transaction=DB::table('payment_transactions')->insertGetId(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,
                    'edition_payment_method_id'=>$method->id,'provider_name'=>$method->provider_name,'account_fingerprint'=>$fingerprint,
                    'verified_reference'=>$v['verified_reference'],'normalized_reference'=>$ref,'verified_amount_centavos'=>$amount,'paid_at'=>$paid,
                    'verified_by'=>$actor->id,'verified_at'=>$now,'verification_notes'=>$v['reason'],'status'=>'verified','created_at'=>$now,'updated_at'=>$now]);
                DB::table('payment_allocations')->insert(['payment_transaction_id'=>$transaction,'registration_id'=>$r->id,'congress_edition_id'=>$e->id,
                    'payment_claim_id'=>$c->id,'amount_centavos'=>$r->amount_due_centavos,'allocated_by'=>$actor->id,'allocated_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
                }
            }
            if ($c) DB::table('payment_claims')->where('id',$c->id)->update(['status'=>$decision==='approved'?'verified':$decision,
                'reviewed_by'=>$actor->id,'reviewed_at'=>$now,'review_reason'=>$v['reason'],'updated_at'=>$now]);
            $previousStatus=$r->status;
            DB::table('registrations')->where('id',$r->id)->update(['status'=>$decision,'reviewed_by'=>$actor->id,'reviewed_at'=>$now,
                'review_reason'=>$v['reason'],'approved_at'=>$decision==='approved'?$now:null,'updated_at'=>$now]);
            if ($decision==='approved') {
                $r=DB::table('registrations')->where('id',$r->id)->sole();
                app(\App\Services\IndividualAttendance::class)->issue($r,(int)$actor->id);
                if($current->approval_email_enabled)app(\App\Services\CongressDelivery::class)->ticket($r,(int)$actor->id);
                if($r->kind==='bulk')foreach(DB::table('participants')->where('registration_id',$r->id)->where('status','active')->lockForUpdate()->get() as $member)
                    app(\App\Services\BulkMemberVerification::class)->confirm($r,$member,(int)$actor->id);
            }
            if($decision==='rejected'&&$r->kind==='bulk'){
                foreach(DB::table('participants')->where('registration_id',$r->id)->pluck('id') as $memberId) \App\Services\BulkMemberVerification::cancelPending((int)$memberId);
                DB::table('participants')->where('registration_id',$r->id)->whereNotNull('bulk_email_token_hash')->update(['bulk_email_token_hash'=>null,'updated_at'=>now()]);
            }
            if ($decision==='rejected' && DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->value('approval_email_enabled')) {
                if (!app(\App\Services\CongressDelivery::class)->ready()) throw ValidationException::withMessages(['decision'=>'Email delivery is not ready. Restore email delivery before reviewing.']);
                app(\App\Services\CongressDelivery::class)->registrationRejected($r,(int)$actor->id);
            }
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_user_id'=>$actor->id,
                'actor_type'=>'personnel','actor_role'=>$actor->account_type==='super_admin'?'super_admin':'registration_committee','module'=>'registration','action'=>'registration.'.$decision,
                'subject_type'=>'registration','subject_id'=>(string)$r->id,'result'=>'success','reason'=>$v['reason'],
                'metadata'=>json_encode(['claim_id'=>$c?->id,'previous_status'=>$previousStatus,'distinct_name_groups_verified'=>count($duplicateNames),'duplicate_evidence'=>$duplicateNames?trim($v['duplicate_evidence']):null],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        });
        \App\Services\WorkspaceNotice::success('Registration decision saved. Check the email status for delivery progress.');
        return back(303);
    }
}
