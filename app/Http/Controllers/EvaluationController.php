<?php
namespace App\Http\Controllers;

use App\Services\IndividualAttendance;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

final class EvaluationController extends Controller
{
    private function current(bool $lock=false): ?object { return app(IndividualAttendance::class)->current($lock); }
    private function version(int $edition): ?object { return DB::table('evaluation_versions')->where('congress_edition_id',$edition)->where('status','published')->first(); }
    private function open(object $edition): bool {
        $s=DB::table('edition_settings')->where('congress_edition_id',$edition->id)->where('status','published')->first();
        return $s && $s->evaluation_enabled && $s->evaluation_opens_at && $s->evaluation_closes_at && now()->gte(CarbonImmutable::parse($s->evaluation_opens_at)) && now()->lt(CarbonImmutable::parse($s->evaluation_closes_at));
    }
    private function staff(Request $r,?object $e,string $ability): void {
        abort_unless($e ? $r->user()->can('mritcong.'.$ability,$e->id) : $r->user()->can('mritcong.admin'),403);
    }
    private function lockActor(Request $r): void {
        abort_unless(DB::table('users')->where('id',$r->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(),403);
    }
    private function noStore($response) {return $response->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer')->header('X-Robots-Tag','noindex, nofollow');}
    private function audit(Request $r,int $edition,string $action,string $subject,int $id,?string $reason): void {
        DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$edition,'actor_user_id'=>$r->user()->id,'actor_type'=>'personnel','actor_role'=>$r->user()->account_type,'module'=>'evaluation','action'=>$action,'subject_type'=>$subject,'subject_id'=>(string)$id,'result'=>'success','reason'=>$reason,'occurred_at'=>now()]);
    }
    public function index(Request $r) {
        $e=$this->current();$this->staff($r,$e,'evaluation.view');$v=$e?$this->version($e->id):null;
        $filters=\App\Services\ManagementList::filters($r,['submitted','not_submitted']);
        $questions=$v?DB::table('evaluation_questions')->where('evaluation_version_id',$v->id)->orderBy('sort_order')->get(['id','prompt','question_type','configuration']):[];
        $rows=$e?\App\Services\ManagementList::apply(DB::table('attendance_records as a')->join('participants as p','p.id','=','a.participant_id')->join('registrations as r','r.id','=','a.registration_id')
            ->where('a.congress_edition_id',$e->id)->whereNull('a.voided_at')->where('r.status','approved')->where('p.status','active')->whereColumn('p.occupant_version','a.occupant_version')
            ->select(['p.id','p.full_name','r.reference_code'])->selectSub(DB::table('evaluation_submissions as s')->whereColumn('s.participant_id','p.id')->whereColumn('s.occupant_version','p.occupant_version')->whereNull('s.voided_at')->select('s.submitted_at')->limit(1),'submitted_at')->orderBy('p.id'),$filters,['p.full_name','r.reference_code'],'p.full_name','p.id',function($q,$s){$sub=DB::table('evaluation_submissions as es')->whereColumn('es.participant_id','p.id')->whereColumn('es.occupant_version','p.occupant_version')->whereNull('es.voided_at');$s==='submitted'?$q->whereExists($sub):$q->whereNotExists($sub);})->paginate(25)->withQueryString():null;
        return Inertia::render('admin/evaluation',['edition'=>$e?->title,'version'=>$v?->version,'title'=>$v?->title,'instructions'=>$v?->instructions,'questions'=>$questions,'rows'=>$rows,'listFilters'=>$filters,'open'=>$e?$this->open($e):false,'admin'=>$r->user()->can('mritcong.admin'),'csrf'=>csrf_token()]);
    }
    public function attendeeStatus(Request $r) {
        $e=$this->current();$this->staff($r,$e,'evaluation.view');
        $statuses=['present','attendance_pending','evaluation_pending','evaluation_completed','certificate_issued','certificate_pending','email_attention','email_verification_pending','pdf_requested','pdf_not_requested'];
        $filters=\App\Services\ManagementList::filters($r,$statuses);
        $kind=$r->query('kind','');abort_unless(is_string($kind)&&in_array($kind,['','individual','bulk'],true),422,'Invalid registration type.');
        $rows=null;$summary=null;
        if($e){
            // Every join is restricted to the current occupant, approved registration and active evidence.
            $query=DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')
                ->leftJoin('attendance_records as a',function($j){$j->on('a.participant_id','=','p.id')->on('a.registration_id','=','r.id')->on('a.occupant_version','=','p.occupant_version')->on('a.congress_edition_id','=','r.congress_edition_id')->whereNull('a.voided_at');})
                ->leftJoin('evaluation_submissions as s',function($j){$j->on('s.participant_id','=','p.id')->on('s.registration_id','=','r.id')->on('s.occupant_version','=','p.occupant_version')->on('s.attendance_record_id','=','a.id')->on('s.congress_edition_id','=','r.congress_edition_id')->whereNull('s.voided_at');})
                ->leftJoin('certificates as c',function($j){$j->on('c.participant_id','=','p.id')->on('c.registration_id','=','r.id')->on('c.occupant_version','=','p.occupant_version')->on('c.evaluation_submission_id','=','s.id')->on('c.congress_edition_id','=','r.congress_edition_id')->whereNull('c.revoked_at');})
                ->where('r.congress_edition_id',$e->id)->where('r.status','approved')->where('p.status','active')
                ->select('p.id','p.full_name','r.kind','r.reference_code','r.institution_name_snapshot','a.checked_in_at','s.submitted_at','s.preferred_certificate_name','c.id as certificate_id','c.status as certificate_status','c.reference_code as certificate_reference','c.issued_at','s.certificate_delivery_verified_at')
                ->selectRaw("(SELECT verified_at FROM registration_email_verifications ev WHERE ev.ticket_key=r.public_id AND ev.congress_edition_id=r.congress_edition_id AND ev.kind=r.kind AND ev.email=lower(r.contact_email)) AS registration_email_verified_at")
                ->selectRaw("CASE WHEN s.certificate_delivery_email IS NOT NULL THEN true WHEN p.email IS NULL OR p.email = '' THEN false ELSE true END AS has_email")
                ->selectRaw("CASE WHEN s.certificate_delivery_email IS NOT NULL THEN s.certificate_delivery_verified_at IS NOT NULL ELSE r.kind='individual' AND p.occupant_version=1 AND EXISTS (SELECT 1 FROM registration_email_verifications ev WHERE ev.ticket_key=r.public_id AND ev.congress_edition_id=r.congress_edition_id AND ev.kind='individual' AND ev.email=lower(r.contact_email) AND ev.email=lower(p.email) AND ev.verified_at IS NOT NULL) END AS certificate_email_eligible")
                ->selectRaw("CASE WHEN s.certificate_delivery_email IS NOT NULL AND s.certificate_delivery_verified_at IS NULL THEN true ELSE false END AS email_verification_pending")
                ->selectSub(DB::table('email_messages as em')->whereColumn('em.certificate_id','c.id')->whereColumn('em.congress_edition_id','r.congress_edition_id')->whereColumn('em.participant_id','p.id')->whereColumn('em.occupant_version','p.occupant_version')->where('em.kind','certificate_issued')->orderByDesc('em.id')->limit(1)->select('em.status'),'email_status')
                ->selectSub(DB::table('email_messages as em')->whereColumn('em.certificate_id','c.id')->whereColumn('em.congress_edition_id','r.congress_edition_id')->whereColumn('em.participant_id','p.id')->whereColumn('em.occupant_version','p.occupant_version')->where('em.kind','certificate_issued')->orderByDesc('em.id')->limit(1)->select('em.accepted_at'),'email_accepted_at')
                ->selectSub(DB::table('audit_logs as al')->whereColumn('al.congress_edition_id','r.congress_edition_id')->whereRaw('al.subject_id = c.id::text')->where('al.subject_type','certificate')->where('al.action','certificate.personal_pdf_requested')->where('al.actor_type','public')->where('al.result','success')->selectRaw('min(al.occurred_at)'),'pdf_requested_at');
            $base=DB::query()->fromSub($query,'t');
            $summary=(clone $base)->selectRaw("count(*) as approved, count(checked_in_at) as present, count(submitted_at) as evaluated, count(*) filter (where certificate_status='issued') as issued, count(*) filter (where email_status in ('accepted','delivered')) as email_accepted, count(pdf_requested_at) as pdf_requested")->first();
            if($kind!=='')$base->where('kind',$kind);
            $filtered=\App\Services\ManagementList::apply($base->orderBy('id'),$filters,['full_name','reference_code','institution_name_snapshot','preferred_certificate_name'],'full_name','id',function($q,$status){
                match($status){
                    'present'=>$q->whereNotNull('checked_in_at'), 'attendance_pending'=>$q->whereNull('checked_in_at'),
                    'evaluation_pending'=>$q->whereNotNull('checked_in_at')->whereNull('submitted_at'), 'evaluation_completed'=>$q->whereNotNull('submitted_at'),
                    'certificate_issued'=>$q->where('certificate_status','issued'), 'certificate_pending'=>$q->whereNotNull('submitted_at')->where(fn($b)=>$b->whereNull('certificate_status')->orWhere('certificate_status','<>','issued')),
                    'email_verification_pending'=>$q->where('email_verification_pending',true),
                    'email_attention'=>$q->where('certificate_status','issued')->where(fn($b)=>$b->whereNull('email_status')->orWhereIn('email_status',['failed','bounced','uncertain','cancelled'])),
                    'pdf_requested'=>$q->whereNotNull('pdf_requested_at'), 'pdf_not_requested'=>$q->where('certificate_status','issued')->whereNull('pdf_requested_at'),
                };
            });
            if($r->routeIs('attendee-status.export')){
                return response()->streamDownload(function()use($filtered){
                    $f=fopen('php://output','wb');
                    $write=static function(array $values)use($f){fputcsv($f,array_map(static function($value){$text=(string)($value??'');return preg_match('/\A[\s\x{FEFF}]*[=+@-]|\A[\t\r\n]/u',$text)?"'".$text:$text;},$values),',','"','');};
                    $date=static fn($value)=>$value?CarbonImmutable::parse($value)->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'):'';
                    $write(['Attendee','Institution','Registration type','Reference','Registration contact verified (Manila)','Attendance (Manila)','Evaluation (Manila)','Certificate name','Certificate status','Certificate issued (Manila)','Email verification','Certificate delivery address eligible','Certificate email status','Email accepted (Manila)','Personal PDF requested (Manila)']);
                    foreach($filtered->cursor() as $row)$write([$row->full_name,$row->institution_name_snapshot,$row->kind,$row->reference_code,$date($row->registration_email_verified_at),$date($row->checked_in_at),$date($row->submitted_at),$row->submitted_at?($row->preferred_certificate_name??$row->full_name):'', $row->certificate_status??'not_generated',$date($row->issued_at),$row->email_verification_pending?'pending':($row->certificate_delivery_verified_at?'verified':'not_requested'),($row->certificate_email_eligible?'yes':'no'),$row->email_status??($row->certificate_email_eligible?'no_email_record':'no_verified_delivery_email'),$date($row->email_accepted_at),$date($row->pdf_requested_at)]);
                    fclose($f);
                },'mritcong-attendee-status.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
            }
            $rows=$filtered->paginate(25)->withQueryString();
        }
        abort_if($r->routeIs('attendee-status.export'),404);
        return Inertia::render('admin/attendee-status',['edition'=>$e?->title,'rows'=>$rows,'summary'=>$summary,'listFilters'=>$filters,'kind'=>$kind,'statuses'=>$statuses]);
    }
    public function publish(Request $r) {
        $v=$r->validate(['title'=>'required|string|max:200','instructions'=>'nullable|string|max:4000','questions'=>'required|array|min:1|max:30','questions.*.prompt'=>'required|string|max:500','questions.*.type'=>'required|in:scale,long_text,single_choice,multiple_choice,short_text','questions.*.options'=>'nullable|array|max:20','questions.*.options.*'=>'required|string|max:250','expected_version'=>'required|integer|min:0','confirmed'=>'accepted']);
        foreach($v['questions'] as &$q){if(in_array($q['type'],['single_choice','multiple_choice'],true)){ $q['options']=array_values(array_map('trim',$q['options']??[])); abort_unless(count($q['options'])>=2 && count(array_unique($q['options']))===count($q['options']) && !in_array('',$q['options'],true),422,'Enter at least two different answer choices.'); }} unset($q);
        DB::transaction(function()use($r,$v){
            $this->lockActor($r);abort_unless($r->user()->can('mritcong.admin'),403);$e=$this->current(true);abort_unless($e,409);
            $old=$this->version($e->id);abort_unless((int)($old?->version??0)===(int)$v['expected_version'],409,'Questionnaire changed. Reload.');
            $next=(int)DB::table('evaluation_versions')->where('congress_edition_id',$e->id)->max('version')+1;
            if($old)DB::table('evaluation_versions')->where('id',$old->id)->update(['status'=>'retired','retired_at'=>now(),'updated_at'=>now()]);
            $id=DB::table('evaluation_versions')->insertGetId(['congress_edition_id'=>$e->id,'version'=>$next,'title'=>$v['title'],'instructions'=>$v['instructions']??null,'status'=>'published','created_by'=>$r->user()->id,'published_by'=>$r->user()->id,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            foreach($v['questions'] as $i=>$q)DB::table('evaluation_questions')->insert(['evaluation_version_id'=>$id,'question_key'=>'q'.($i+1),'prompt'=>$q['prompt'],'question_type'=>$q['type'],'is_required'=>true,'configuration'=>json_encode($q['type']==='scale'?['min'=>1,'max'=>5]:(in_array($q['type'],['single_choice','multiple_choice'],true)?['options'=>$q['options']]:['max_length'=>$q['type']==='short_text'?255:2000])),'sort_order'=>$i,'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,$e->id,'evaluation.publish','evaluation_version',$id,null);
        });\App\Services\WorkspaceNotice::success('Evaluation questionnaire published.');
        return back(303);
    }
    public function issue(Request $r,int $participant) {
        $v=$r->validate(['confirmed'=>'accepted','reason'=>'required|string|max:1000']);
        $token=DB::transaction(function()use($r,$participant,$v){
            $this->lockActor($r);$e=$this->current(true);abort_unless($e&&($r->user()->can('mritcong.admin')||$r->user()->can('mritcong.evaluation.support',$e->id)),403);
            abort_unless($this->version($e->id),409,'Publish a questionnaire first.');
            $p=DB::table('participants')->where('id',$participant)->where('status','active')->lockForUpdate()->first();abort_unless($p,404);
            $reg=DB::table('registrations')->where('id',$p->registration_id)->where('congress_edition_id',$e->id)->where('status','approved')->first();abort_unless($reg,404);
            abort_unless(DB::table('attendance_records')->where('participant_id',$p->id)->where('registration_id',$reg->id)->where('occupant_version',$p->occupant_version)->whereNull('voided_at')->exists(),409,'Attendance required.');
            abort_if(DB::table('evaluation_submissions')->where('participant_id',$p->id)->whereNull('voided_at')->exists(),409,'Evaluation already completed.');
            DB::table('participant_access_credentials')->where('participant_id',$p->id)->where('purpose','evaluation')->whereNull('revoked_at')->update(['revoked_at'=>now(),'revoked_by'=>$r->user()->id,'revocation_reason'=>'Replaced by authorized staff']);
            $token=bin2hex(random_bytes(32));$id=DB::table('participant_access_credentials')->insertGetId(['public_id'=>(string)Str::uuid(),'registration_id'=>$reg->id,'participant_id'=>$p->id,'occupant_version'=>$p->occupant_version,'purpose'=>'evaluation','token_hash'=>hash('sha256',$token),'token_ciphertext'=>Crypt::encryptString($token),'issued_at'=>now(),'expires_at'=>now()->addDays(7),'issued_by'=>$r->user()->id]);
            $this->audit($r,$e->id,'evaluation.access_issued','participant_access_credential',$id,$v['reason']);return $token;
        });return $this->noStore(response()->json(['code'=>$token]));
    }
    private function eligibility(Request $r,object $e): ?array {
        $id=$r->session()->get('evaluation.access_id');if(!$id)return null;
        $c=DB::table('participant_access_credentials')->where('id',$id)->where('purpose','evaluation')->whereNull('revoked_at')->where('expires_at','>',now())->first();if(!$c)return null;
        $reg=DB::table('registrations')->where('id',$c->registration_id)->where('congress_edition_id',$e->id)->where('status','approved')->first();if(!$reg)return null;
        $p=DB::table('participants')->where('id',$c->participant_id)->where('registration_id',$reg->id)->where('occupant_version',$c->occupant_version)->where('status','active')->first();if(!$p)return null;
        $a=DB::table('attendance_records')->where('participant_id',$p->id)->where('registration_id',$reg->id)->where('occupant_version',$p->occupant_version)->whereNull('voided_at')->first();if(!$a)return null;
        return [$c,$p,$a];
    }
    public function show(Request $r) {
        $e=$this->current();$eligible=$e&&!$r->is('evaluation/open')?$this->eligibility($r,$e):null;$v=$e?$this->version($e->id):null;
        $submission=$eligible?\App\Services\CertificateDeliveryAddress::submission($eligible[1]):null;$done=(bool)$submission;
        $ready=$eligible&&$v&&$this->open($e)&&!$done;
        $certificateReady=$done&&DB::table('certificates')->where('participant_id',$eligible[1]->id)->where('occupant_version',$eligible[1]->occupant_version)->where('status','issued')->whereNull('revoked_at')->exists();
        return $this->noStore(response()->view('public.evaluation',['edition'=>$e?->title,'version'=>$ready?$v:null,'questions'=>$ready?DB::table('evaluation_questions')->where('evaluation_version_id',$v->id)->orderBy('sort_order')->get():[],'done'=>$done,'deliveryEmail'=>$submission?->certificate_delivery_email,'registeredEmailVerified'=>$eligible?\App\Services\CertificateDeliveryAddress::registeredEmailVerified($eligible[1]):false,'deliveryVerified'=>(bool)$submission?->certificate_delivery_verified_at,'certificateReady'=>$certificateReady,'authorized'=>(bool)$eligible,'profile'=>$ready?['name'=>$eligible[1]->full_name,'email'=>$eligible[1]->email,'institution'=>DB::table('registrations')->where('id',$eligible[1]->registration_id)->value('institution_name_snapshot')]:null]));
    }
    public function access(Request $r) {
        $r->session()->forget('evaluation.access_id');$code=$r->input('code');
        abort_unless(is_string($code)&&preg_match('/\A[a-f0-9]{64}\z/D',$code),422,'Invalid access code.');
        $c=DB::table('participant_access_credentials')->where('token_hash',hash('sha256',$code))->where('purpose','evaluation')->whereNull('revoked_at')->where('expires_at','>',now())->first();abort_unless($c,403,'Invalid or expired access code.');
        $r->session()->put('evaluation.access_id',$c->id);$e=$this->current();if(!$e||!$this->eligibility($r,$e)){$r->session()->forget('evaluation.access_id');if(!$r->expectsJson())return $this->noStore(redirect('/evaluation/open',303)->withErrors(['code'=>'Evaluation access is not available yet. Make sure your attendance has been recorded, then open your private link again.']));abort(403,'Evaluation access is unavailable.');}
        $r->session()->regenerate();return $this->noStore(redirect('/evaluation',303));
    }
    public function group(Request $r) {
        $e=$this->current();$members=[];$registration=null;
        $id=$r->is('evaluation/group/open')?null:$r->session()->get('evaluation.group_id');
        if($id && $e){
            $access=DB::table('representative_access_credentials')->where('id',$id)->where('purpose','member_distribution')->whereNull('revoked_at')->where('expires_at','>',now())->first();
            $registration=$access?DB::table('registrations')->where('id',$access->registration_id)->where('congress_edition_id',$e->id)->where('status','approved')->where('kind','bulk')->where('contact_email',$access->recipient_email)->first():null;
            if($registration){
                $rows=DB::table('participants as p')->leftJoin('participant_access_credentials as c',function($j){$j->on('c.participant_id','=','p.id')->on('c.registration_id','=','p.registration_id')->on('c.occupant_version','=','p.occupant_version')->where('c.purpose','evaluation')->whereNull('c.revoked_at')->where('c.expires_at','>',now());})->where('p.registration_id',$registration->id)->where('p.status','active')->orderBy('p.slot_number')->get(['p.full_name','c.token_ciphertext','c.token_hash']);
                foreach($rows as $p){$code=null;if($p->token_ciphertext){$candidate=Crypt::decryptString($p->token_ciphertext);if(hash_equals($p->token_hash,hash('sha256',$candidate)))$code=$candidate;}$members[]=['name'=>$p->full_name,'code'=>$code];}
            }else $r->session()->forget('evaluation.group_id');
        }
        return $this->noStore(response()->view('public.evaluation-group',['registration'=>$registration,'members'=>$members,'edition'=>$e?->title]));
    }
    public function groupAccess(Request $r) {
        $r->session()->forget('evaluation.group_id');$code=$r->input('code');
        abort_unless(is_string($code)&&preg_match('/\A[a-f0-9]{64}\z/D',$code),422,'Invalid access code.');
        $e=$this->current();abort_unless($e,403);
        $c=DB::table('representative_access_credentials')->where('token_hash',hash('sha256',$code))->where('purpose','member_distribution')->whereNull('revoked_at')->where('expires_at','>',now())->first();
        abort_unless($c&&DB::table('registrations')->where('id',$c->registration_id)->where('congress_edition_id',$e->id)->where('kind','bulk')->where('status','approved')->where('contact_email',$c->recipient_email)->exists(),403,'Invalid or expired group access.');
        $r->session()->regenerate();$r->session()->put('evaluation.group_id',$c->id);return $this->noStore(redirect('/evaluation/group',303));
    }
    public function groupExit(Request $r) {$r->session()->forget('evaluation.group_id');return $this->noStore(redirect('/evaluation/group',303));}
    public function submit(Request $r) {
        $data=$r->validate(['version_id'=>'required|integer','answers'=>'required|array|max:30','answers.*'=>'required','preferred_certificate_name'=>'nullable|string|max:255','certificate_delivery_email'=>'nullable|string|email:rfc|max:254|confirmed']);
        $completed=DB::transaction(function()use($r,$data){
            $e=$this->current(true);abort_unless($e&&$this->open($e),403,'Evaluation is closed.');$eligible=$this->eligibility($r,$e);abort_unless($eligible,403);[$c,$p,$a]=$eligible;
            abort_if(DB::table('evaluation_submissions')->where('participant_id',$p->id)->whereNull('voided_at')->exists(),409,'Evaluation already completed.');
            $v=$this->version($e->id);abort_unless($v&&(int)$v->id===(int)$data['version_id'],409,'Questionnaire changed. Reload.');
            $questions=DB::table('evaluation_questions')->where('evaluation_version_id',$v->id)->get();$answers=[];
            abort_unless(count($data['answers'])===$questions->count(),422,'Answer every question.');
            foreach($questions as $q){
                $answer=$data['answers'][$q->id]??null;$cfg=json_decode($q->configuration??'{}',true);$options=$cfg['options']??[];
                if($q->question_type==='multiple_choice'){
                    abort_unless(is_array($answer)&&array_is_list($answer)&&count($answer)>0&&count($answer)<=count($options),422,'Choose at least one listed answer.');
                    foreach($answer as $choice) abort_unless(is_string($choice)&&in_array($choice,$options,true),422,'Choose only listed answers.');
                    abort_unless(count(array_unique($answer))===count($answer),422,'Choose each answer only once.');
                }else{
                    abort_unless(is_string($answer)&&trim($answer)!==''&&mb_strlen($answer)<=2000,422,'Answer every question.');
                    if($q->question_type==='scale'){abort_unless(in_array($answer,['1','2','3','4','5'],true),422,'Choose a rating from 1 to 5.');$answer=(int)$answer;}
                    elseif($q->question_type==='single_choice')abort_unless(in_array($answer,$options,true),422,'Choose a listed answer.');
                    elseif($q->question_type==='short_text')abort_unless(mb_strlen($answer)<=255,422,'Use 255 characters or fewer.');
                    else abort_unless($q->question_type==='long_text',422,'Unsupported question type.');
                }$answers[$q->id]=$answer;
            }
            // The authenticated evaluation access identifies the actual attendee, not the editable printed name.
            $preferred=isset($data['preferred_certificate_name'])?trim($data['preferred_certificate_name']):null;
            if($preferred!==null && $preferred!==''){
                $encoded=@iconv('UTF-8','Windows-1252',$preferred);
                if(!preg_match('/\A[\p{L}\p{M} .\x{2019}\x{0027}-]+\z/uD',$preferred)||!preg_match('/\p{L}/u',$preferred)||$encoded===false||strlen($encoded)>255) throw \Illuminate\Validation\ValidationException::withMessages(['preferred_certificate_name'=>'Enter your name using letters, spaces, periods, hyphens or apostrophes supported by the certificate font.']);
            }else $preferred=null;
            $email=isset($data['certificate_delivery_email'])?trim($data['certificate_delivery_email']):null;
            if($email!==null && ($email==='' || (strcasecmp($email,(string)$p->email)===0 && \App\Services\CertificateDeliveryAddress::registeredEmailVerified($p))))$email=null;
            if($email && !filter_var($email,FILTER_VALIDATE_EMAIL)) throw \Illuminate\Validation\ValidationException::withMessages(['certificate_delivery_email'=>'Enter a valid email address.']);
            $id=DB::table('evaluation_submissions')->insertGetId(['public_id'=>(string)Str::uuid(),'request_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'registration_id'=>$p->registration_id,'participant_id'=>$p->id,'occupant_version'=>$p->occupant_version,'attendance_record_id'=>$a->id,'evaluation_version_id'=>$v->id,'participant_access_credential_id'=>$c->id,'preferred_certificate_name'=>$preferred,'certificate_delivery_email'=>$email,'submitted_at'=>now()]);
            foreach($answers as $qid=>$answer)DB::table('evaluation_answers')->insert(['evaluation_submission_id'=>$id,'evaluation_version_id'=>$v->id,'evaluation_question_id'=>$qid,'answer'=>json_encode($answer,JSON_THROW_ON_ERROR)]);
            return [(int)$e->id,(int)$p->id,(int)$id];
        });
        // Evaluation is already recorded. A certificate failure must not undo it.
        try {app(\App\Services\CertificateIssuance::class)->issue($completed[1],null,null,$completed[2],$completed[0]);}
        catch(\Throwable) { \Illuminate\Support\Facades\Log::warning('Automatic certificate not generated; staff can review eligible participants.'); }
        // Verification must not undo an already completed evaluation or issued PDF.
        try { DB::transaction(function()use($r){
            $e=$this->current(true);$eligible=$e?$this->eligibility($r,$e):null;
            if(!$eligible)return;$p=$eligible[1];$submission=\App\Services\CertificateDeliveryAddress::submission($p);
            if($submission && DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->where('certificate_delivery_enabled',true)->exists()) app(\App\Services\CongressDelivery::class)->verification($e,$p,$submission);
        }); } catch(\Throwable) { \Illuminate\Support\Facades\Log::warning('Certificate email verification could not be queued.'); }
        return $this->noStore(redirect('/evaluation',303));
    }
    public function requestDeliveryVerification(Request $r) {
        $queued=DB::transaction(function()use($r){
            $e=$this->current(true);$eligible=$e?$this->eligibility($r,$e):null;abort_unless($eligible,403);$p=$eligible[1];
            $submission=\App\Services\CertificateDeliveryAddress::submission($p);abort_unless($submission&&$submission->certificate_delivery_email&&!$submission->certificate_delivery_verified_at,409);
            abort_unless(DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->where('certificate_delivery_enabled',true)->exists(),409,'Certificate email delivery is unavailable.');
            return app(\App\Services\CongressDelivery::class)->verification($e,$p,$submission);
        });
        return $this->noStore(redirect('/evaluation',303)->with('delivery_notice',$queued?'Verification email queued. Check your inbox and spam folder.':'Cannot send a new code right now. Wait at least one minute between requests; up to three per day. Contact the Registration Committee for help.'));
    }
    public function correctDeliveryEmail(Request $r) {
        $data=$r->validate(['certificate_delivery_email'=>'required|string|email:rfc|max:254|confirmed']);
        $email=trim($data['certificate_delivery_email']);
        abort_unless(filter_var($email,FILTER_VALIDATE_EMAIL),422,'Enter a valid email address.');
        DB::transaction(function()use($r,$email){
            $e=$this->current(true);$eligible=$e?$this->eligibility($r,$e):null;abort_unless($eligible,403);$p=$eligible[1];
            $s=\App\Services\CertificateDeliveryAddress::submission($p);abort_unless($s&&!$s->certificate_delivery_verified_at&&($s->certificate_delivery_email||!\App\Services\CertificateDeliveryAddress::registeredEmailVerified($p)),409,'Only an unverified delivery address can be added or corrected.');
            abort_if($s->certificate_delivery_email!==null&&strcasecmp($s->certificate_delivery_email,$email)===0,422,'Enter a different email address.');
            DB::table('evaluation_submissions')->where('id',$s->id)->update(['certificate_delivery_email'=>$email,'certificate_delivery_token_hash'=>null,'certificate_delivery_expires_at'=>null]);
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_type'=>'public','module'=>'evaluation','action'=>'evaluation.delivery_email_corrected','subject_type'=>'evaluation_submission','subject_id'=>(string)$s->id,'result'=>'success','occurred_at'=>now()]);
        });
        return $this->noStore(redirect('/evaluation',303)->with('delivery_notice','Delivery email saved. Previous verification codes are no longer valid. Request a new code when available.'));
    }
    public function verifyDeliveryEmail(Request $r) {
        $code=$r->input('verification_code');abort_unless(is_string($code)&&preg_match('/\A[a-f0-9]{32}\z/D',$code),422,'Enter the verification code from your email.');
        $verified=DB::transaction(function()use($r,$code){
            $e=$this->current(true);$eligible=$e?$this->eligibility($r,$e):null;abort_unless($eligible,403);$p=$eligible[1];
            $s=\App\Services\CertificateDeliveryAddress::submission($p);abort_unless($s&&$s->certificate_delivery_email,409);
            if($s->certificate_delivery_verified_at)return true;
            if(!$s->certificate_delivery_token_hash || !$s->certificate_delivery_expires_at || CarbonImmutable::parse($s->certificate_delivery_expires_at)->lte(now()) || !hash_equals($s->certificate_delivery_token_hash,hash('sha256',$code)))return false;
            DB::table('evaluation_submissions')->where('id',$s->id)->update(['certificate_delivery_verified_at'=>now(),'certificate_delivery_token_hash'=>null,'certificate_delivery_expires_at'=>null]);
            $cert=DB::table('certificates')->where('evaluation_submission_id',$s->id)->where('occupant_version',$p->occupant_version)->where('status','issued')->whereNull('revoked_at')->first();
            if($cert && DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->where('certificate_generation_enabled',true)->where('certificate_delivery_enabled',true)->exists()) app(\App\Services\CongressDelivery::class)->certificate($cert->id,null);
            return true;
        });
        if(!$verified)return $this->noStore(redirect('/evaluation',303)->withErrors(['verification_code'=>'Incorrect or expired code. Request a new code if necessary.']));
        return $this->noStore(redirect('/evaluation',303)->with('delivery_notice','Email verified. Check the certificate delivery status separately.'));
    }
}
