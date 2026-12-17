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
    /** Edition-specific setup is administrator-only and never changes the current edition. */
    private function configurationEdition(Request $r, ?int $edition, bool $lock=false): ?object {
        if($edition===null)return $this->current($lock);
        abort_unless($r->user()->can('mritcong.admin'),403);
        $q=DB::table('congress_editions')->where('id',$edition)->whereIn('status',['draft','published']);
        $row=($lock?$q->lockForUpdate():$q)->first();abort_unless($row,404);return $row;
    }
    private function current(bool $lock=false): ?object { return app(IndividualAttendance::class)->current($lock); }
    private function version(int $edition): ?object { return DB::table('evaluation_versions')->where('congress_edition_id',$edition)->where('status','published')->first(); }
    /** Competition membership adds applicable questions to one congress evaluation, never a second submission. */
    private function applicableQuestions(object $version, object $participant) {
        $registration=DB::table('registrations')->where('id',$participant->registration_id)->where('congress_edition_id',$version->congress_edition_id)->where('status','approved')->first();
        abort_unless($registration,403);
        $competition=DB::table('competition_members as m')->join('competition_registrations as cr','cr.id','=','m.competition_registration_id')
            ->where('m.participant_id',$participant->id)->where('m.occupant_version',$participant->occupant_version)->whereNull('m.removed_at')
            ->where('cr.congress_edition_id',$version->congress_edition_id)->where('cr.status','approved')->exists();
        return DB::table('evaluation_questions')->where('evaluation_version_id',$version->id)->orderBy('sort_order')->get()->filter(function($q)use($registration,$competition){
            $audience=json_decode($q->configuration??'{}',true)['audience']??'all';
            return $audience==='all'||$audience===$registration->kind||($audience==='competition'&&$competition);
        })->values();
    }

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
        DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$edition,'actor_user_id'=>$r->user()->id,'actor_type'=>'personnel','actor_role'=>$r->user()->account_type?->value==='super_admin'?'super_admin':'registration_committee','module'=>'evaluation','action'=>$action,'subject_type'=>$subject,'subject_id'=>(string)$id,'result'=>'success','reason'=>$reason,'occurred_at'=>now()]);
    }
    public function index(Request $r, ?int $edition=null) {
        $e=$this->configurationEdition($r,$edition);$this->staff($r,$e,'evaluation.view');$v=$e?$this->version($e->id):null;
        $settings=$e?DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->first():null;
        $filters=\App\Services\ManagementList::filters($r,['submitted','not_submitted']);
        $questions=$v?DB::table('evaluation_questions')->where('evaluation_version_id',$v->id)->orderBy('sort_order')->get(['id','prompt','question_type','configuration','is_required']):[];
        $rows=$e&&$edition===null?\App\Services\ManagementList::apply(DB::table('attendance_records as a')->join('participants as p','p.id','=','a.participant_id')->join('registrations as r','r.id','=','a.registration_id')
            ->where('a.congress_edition_id',$e->id)->whereNull('a.voided_at')->where('r.status','approved')->where('p.status','active')->whereRaw('(NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL)')->whereColumn('p.occupant_version','a.occupant_version')
            ->select(['p.id','p.full_name','p.email','r.reference_code'])->selectSub(DB::table('attendee_identities as ai')->whereColumn('ai.participant_id','p.id')->whereColumn('ai.occupant_version','p.occupant_version')->select('ai.attendee_code'),'attendee_code')->selectSub(DB::table('participant_revisions as pr')->whereColumn('pr.participant_id','p.id')->selectRaw('coalesce(max(pr.revision_number),0)'),'revision_number')->selectSub(DB::table('evaluation_submissions as s')->whereColumn('s.participant_id','p.id')->whereColumn('s.occupant_version','p.occupant_version')->whereNull('s.voided_at')->select('s.submitted_at')->limit(1),'submitted_at')->orderBy('p.id'),$filters,['p.full_name','r.reference_code'],'p.full_name','p.id',function($q,$s){$sub=DB::table('evaluation_submissions as es')->whereColumn('es.participant_id','p.id')->whereColumn('es.occupant_version','p.occupant_version')->whereNull('es.voided_at');$s==='submitted'?$q->whereExists($sub):$q->whereNotExists($sub);})->paginate(25)->withQueryString():null;
        return Inertia::render('admin/evaluation',['configurationBase'=>$edition!==null?'/admin/congress-editions/'.$edition.'/evaluation':null,'edition'=>$e?->title,'editionId'=>$e?->id,'version'=>$v?->version,'title'=>$v?->title,'instructions'=>$v?->instructions,'questions'=>$questions,'rows'=>$rows,'listFilters'=>$filters,'open'=>$e?$this->open($e):false,'shareUrl'=>$e&&$edition===null?rtrim(config('app.url'),'/').'/evaluation':null,'evaluationOpensAt'=>$settings?->evaluation_opens_at?CarbonImmutable::parse($settings->evaluation_opens_at)->setTimezone('Asia/Manila')->toIso8601String():null,'evaluationClosesAt'=>$settings?->evaluation_closes_at?CarbonImmutable::parse($settings->evaluation_closes_at)->setTimezone('Asia/Manila')->toIso8601String():null,'admin'=>$r->user()->can('mritcong.admin'),'canCorrectEmail'=>$edition===null&&$e&&($r->user()->can('mritcong.admin')||$r->user()->can('mritcong.registration.manage',$e->id)),'csrf'=>csrf_token()]);
    }
    /** Share only the public evaluation URL, never an attendee token or private route. */
    public function shareQr(Request $r) {
        $e=$this->current();$this->staff($r,$e,'evaluation.view');abort_unless($e,404);
        $url=rtrim(config('app.url'),'/').'/evaluation';
        $renderer=new \BaconQrCode\Renderer\GDLibRenderer(420,4);
        $png=(new \BaconQrCode\Writer($renderer))->writeString($url);
        return $this->noStore(response($png,200,['Content-Type'=>'image/png','X-Content-Type-Options'=>'nosniff','Content-Disposition'=>'inline; filename="evaluation-qr.png"']));
    }
    public function attendeeStatus(Request $r) {
        $e=$this->current();$this->staff($r,$e,'evaluation.view');
        $statuses=['present','attendance_pending','evaluation_pending','evaluation_completed','certificate_issued','certificate_pending','email_attention','email_verification_pending','pdf_requested','pdf_not_requested','confirmation_attention','confirmation_accepted'];
        $filters=\App\Services\ManagementList::filters($r,$statuses);
        $kind=$r->query('kind','');abort_unless(is_string($kind)&&in_array($kind,['','individual','bulk'],true),422,'Invalid registration type.');
        $rows=null;$summary=null;
        $extra=$r->validate(['school'=>'nullable|integer|min:1','role'=>'nullable|in:student,faculty,professional,other,unknown','per_page'=>'nullable|in:10,25,50','sort_by'=>'nullable|in:name,school,role,reference']);
        $school=isset($extra['school'])?(int)$extra['school']:null;
        $role=$extra['role']??'';$perPage=(int)($extra['per_page']??25);$sortBy=$extra['sort_by']??'name';
        $schools=$e?DB::table('registrations')->where('congress_edition_id',$e->id)->where('status','approved')->select('institution_id','institution_name_snapshot')->distinct()->orderBy('institution_name_snapshot')->get():[];
        if($e){
            // Every join is restricted to the current occupant, approved registration and active evidence.
            $query=DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')
                ->leftJoin('attendee_identities as ai',function($j){$j->on('ai.participant_id','=','p.id')->on('ai.occupant_version','=','p.occupant_version');})
                ->leftJoin('attendance_records as a',function($j){$j->on('a.participant_id','=','p.id')->on('a.registration_id','=','r.id')->on('a.occupant_version','=','p.occupant_version')->on('a.congress_edition_id','=','r.congress_edition_id')->whereNull('a.voided_at');})
                ->leftJoin('evaluation_submissions as s',function($j){$j->on('s.participant_id','=','p.id')->on('s.registration_id','=','r.id')->on('s.occupant_version','=','p.occupant_version')->on('s.attendance_record_id','=','a.id')->on('s.congress_edition_id','=','r.congress_edition_id')->whereNull('s.voided_at');})
                ->leftJoin('certificates as c',function($j){$j->on('c.participant_id','=','p.id')->on('c.registration_id','=','r.id')->on('c.occupant_version','=','p.occupant_version')->on('c.evaluation_submission_id','=','s.id')->on('c.congress_edition_id','=','r.congress_edition_id')->whereNull('c.revoked_at');})
                ->where('r.congress_edition_id',$e->id)->where('r.status','approved')->where('p.status','active')->whereRaw('(NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL)')
                ->select('p.id','p.occupant_version','r.id as registration_id','p.full_name','p.email','p.contact_number','p.role','p.role_detail','p.education_level','p.program','p.year_level','r.institution_address_snapshot','p.participant_code','ai.attendee_code','r.institution_id','r.kind','r.reference_code','r.institution_name_snapshot','a.checked_in_at','s.submitted_at','s.preferred_certificate_name','c.id as certificate_id','c.status as certificate_status','c.reference_code as certificate_reference','c.issued_at','s.certificate_delivery_verified_at')
                ->selectSub(DB::table('participant_revisions as pr')->whereColumn('pr.participant_id','p.id')->selectRaw('coalesce(max(pr.revision_number),0)'),'revision_number')
                ->selectRaw("(r.kind='bulk' AND ai.id IS NOT NULL AND r.congress_edition_id IN (SELECT id FROM congress_editions WHERE congress_date >= (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Manila')::date) AND NOT EXISTS (SELECT 1 FROM qr_credentials old WHERE old.participant_id=p.id) AND EXISTS (SELECT 1 FROM qr_credentials grp WHERE grp.registration_id=r.id AND grp.kind='bulk' AND grp.participant_id IS NULL AND grp.revoked_at IS NULL AND (grp.expires_at IS NULL OR grp.expires_at > CURRENT_TIMESTAMP))) AS can_issue_missing_ticket")
                ->selectRaw("EXISTS (SELECT 1 FROM qr_credentials qr WHERE qr.participant_id=p.id AND qr.registration_id=r.id AND qr.occupant_version=p.occupant_version AND qr.revoked_at IS NULL AND (qr.expires_at IS NULL OR qr.expires_at > CURRENT_TIMESTAMP)) AS has_personal_ticket")
                ->selectRaw("(SELECT em.status FROM email_messages em JOIN qr_credentials qr ON qr.id=em.qr_credential_id WHERE qr.participant_id=p.id AND qr.registration_id=r.id AND qr.occupant_version=p.occupant_version AND qr.kind='individual' AND qr.revoked_at IS NULL AND (qr.expires_at IS NULL OR qr.expires_at > CURRENT_TIMESTAMP) AND em.kind='registration_approved' AND em.registration_id=r.id ORDER BY em.id DESC LIMIT 1) AS ticket_email_status")
                ->selectRaw("(SELECT verified_at FROM registration_email_verifications ev WHERE ev.ticket_key=r.public_id AND ev.congress_edition_id=r.congress_edition_id AND ev.kind=r.kind AND ev.email=lower(r.contact_email)) AS registration_email_verified_at")
                ->selectRaw("CASE WHEN s.certificate_delivery_email IS NOT NULL THEN true WHEN p.email IS NULL OR p.email = '' THEN false ELSE true END AS has_email")
                ->selectRaw("CASE WHEN s.certificate_delivery_email IS NOT NULL THEN s.certificate_delivery_verified_at IS NOT NULL ELSE ((r.kind='individual' AND p.occupant_version=1 AND EXISTS (SELECT 1 FROM registration_email_verifications ev WHERE ev.ticket_key=r.public_id AND ev.congress_edition_id=r.congress_edition_id AND ev.kind='individual' AND ev.email=lower(r.contact_email) AND ev.email=lower(p.email) AND ev.verified_at IS NOT NULL)) OR EXISTS (SELECT 1 FROM registration_email_verifications ev WHERE ev.kind='evaluation' AND ev.congress_edition_id=r.congress_edition_id AND ev.participant_id=p.id AND ev.occupant_version=p.occupant_version AND ev.email=lower(btrim(p.email)) AND ev.verified_at IS NOT NULL)) END AS certificate_email_eligible")
                ->selectRaw("CASE WHEN s.certificate_delivery_email IS NOT NULL AND s.certificate_delivery_verified_at IS NULL THEN true ELSE false END AS email_verification_pending")
                ->selectSub(DB::table('email_messages as em')->whereColumn('em.certificate_id','c.id')->whereColumn('em.congress_edition_id','r.congress_edition_id')->whereColumn('em.participant_id','p.id')->whereColumn('em.occupant_version','p.occupant_version')->where('em.kind','certificate_issued')->orderByDesc('em.id')->limit(1)->select('em.status'),'email_status')
                ->selectSub(DB::table('email_messages as em')->whereColumn('em.certificate_id','c.id')->whereColumn('em.congress_edition_id','r.congress_edition_id')->whereColumn('em.participant_id','p.id')->whereColumn('em.occupant_version','p.occupant_version')->where('em.kind','certificate_issued')->orderByDesc('em.id')->limit(1)->select('em.accepted_at'),'email_accepted_at')
                ->selectSub(DB::table('audit_logs as al')->whereColumn('al.congress_edition_id','r.congress_edition_id')->whereRaw('al.subject_id = c.id::text')->where('al.subject_type','certificate')->where('al.action','certificate.personal_pdf_requested')->where('al.actor_type','public')->where('al.result','success')->selectRaw('min(al.occurred_at)'),'pdf_requested_at');
            $base=DB::query()->fromSub($query,'t');
            if($kind!=='')$base->where('kind',$kind);
            if($school!==null)$base->where('institution_id',$school);
            if($role!=='')$base->where('role',$role);
            $filtered=\App\Services\ManagementList::apply($base->orderBy('id'),$filters,['full_name','reference_code','institution_name_snapshot','preferred_certificate_name','participant_code','attendee_code','email','contact_number','role_detail'],match($sortBy){'school'=>'institution_name_snapshot','role'=>'role','reference'=>'attendee_code',default=>'full_name'},'id',function($q,$status){
                match($status){
                    'present'=>$q->whereNotNull('checked_in_at'), 'attendance_pending'=>$q->whereNull('checked_in_at'),
                    'evaluation_pending'=>$q->whereNotNull('checked_in_at')->whereNull('submitted_at'), 'evaluation_completed'=>$q->whereNotNull('submitted_at'),
                    'certificate_issued'=>$q->where('certificate_status','issued'), 'certificate_pending'=>$q->whereNotNull('submitted_at')->where(fn($b)=>$b->whereNull('certificate_status')->orWhere('certificate_status','<>','issued')),
                    'email_verification_pending'=>$q->where('email_verification_pending',true),
                    'email_attention'=>$q->where('certificate_status','issued')->where(fn($b)=>$b->whereNull('email_status')->orWhereIn('email_status',['failed','bounced','uncertain','cancelled'])),
                    'pdf_requested'=>$q->whereNotNull('pdf_requested_at'), 'pdf_not_requested'=>$q->where('certificate_status','issued')->whereNull('pdf_requested_at'),
                    'confirmation_attention'=>$q->where(fn($b)=>$b->whereNull('ticket_email_status')->orWhereIn('ticket_email_status',['failed','bounced','cancelled','uncertain'])),
                    'confirmation_accepted'=>$q->whereIn('ticket_email_status',['accepted','delivered']),
                };
            });
            if($sortBy!=='name' && $filters['list_sort']==='original') $filtered->reorder()->orderBy(match($sortBy){'school'=>'institution_name_snapshot','role'=>'role',default=>'attendee_code'})->orderBy('id');
            $summary=(clone $filtered)->reorder()->selectRaw("count(*) as approved, count(checked_in_at) as present, count(submitted_at) as evaluated, count(*) filter (where certificate_status='issued') as issued, count(*) filter (where email_status in ('accepted','delivered')) as email_accepted, count(pdf_requested_at) as pdf_requested")->first();
            if($r->routeIs('attendee-status.export')){
                return response()->streamDownload(function()use($filtered){
                    $f=fopen('php://output','wb');
                    $write=static function(array $values)use($f){fputcsv($f,array_map(static function($value){$text=(string)($value??'');return preg_match('/\A[\s\x{FEFF}]*[=+@-]|\A[\t\r\n]/u',$text)?"'".$text:$text;},$values),',','"','');};
                    $date=static fn($value)=>$value?CarbonImmutable::parse($value)->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'):'';
                    $write(['Attendee','Attendee code','Email','Mobile number','Role','Role details','Institution','Registration type','Reference','Registration contact verified (Manila)','Attendance (Manila)','Evaluation (Manila)','Certificate name','Certificate status','Certificate issued (Manila)','Email verification','Certificate delivery address eligible','Certificate email status','Email accepted (Manila)','Personal PDF requested (Manila)','Education level','Program / Strand','Year level','Institution address','Confirmation email status']);
                    foreach($filtered->cursor() as $row)$write([$row->full_name,$row->attendee_code,$row->email,$row->contact_number,$row->role,$row->role_detail,$row->institution_name_snapshot,$row->kind,$row->reference_code,$date($row->registration_email_verified_at),$date($row->checked_in_at),$date($row->submitted_at),$row->submitted_at?($row->preferred_certificate_name??$row->full_name):'', $row->certificate_status??'not_generated',$date($row->issued_at),$row->email_verification_pending?'pending':($row->certificate_delivery_verified_at?'verified':'not_requested'),($row->certificate_email_eligible?'yes':'no'),$row->email_status??($row->certificate_email_eligible?'no_email_record':'no_verified_delivery_email'),$date($row->email_accepted_at),$date($row->pdf_requested_at),$row->education_level,$row->program,$row->year_level,$row->institution_address_snapshot,$row->ticket_email_status??'no_email_record']);
                    fclose($f);
                },'mritcong-attendee-status.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
            }
            $rows=$filtered->paginate($perPage)->withQueryString();
        }
        abort_if($r->routeIs('attendee-status.export'),404);
        return Inertia::render('admin/attendee-status',['edition'=>$e?->title,'rows'=>$rows,'summary'=>$summary,'listFilters'=>$filters,'kind'=>$kind,'statuses'=>$statuses,'schools'=>$schools,'school'=>$school,'role'=>$role,'perPage'=>$perPage,'sortBy'=>$sortBy,'canRetryTicket'=>(bool)($e && $r->user()->can('mritcong.registration.manage',$e->id)),'canAddAttendee'=>(bool)($e&&$e->congress_date&&$e->congress_date>=now('Asia/Manila')->toDateString()&&$r->user()->can('mritcong.registration.manage',$e->id)&&DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->where('internal_participant_enabled',true)->exists())]);
    }
    public function publish(Request $r, ?int $edition=null) {
        $v=$r->validate(['title'=>'required|string|max:200','instructions'=>'nullable|string|max:4000','questions'=>'required|array|min:1|max:30','questions.*.prompt'=>'required|string|max:500','questions.*.type'=>'required|in:scale,matrix,long_text,single_choice,multiple_choice,short_text','questions.*.required'=>'sometimes|boolean','questions.*.audience'=>'sometimes|required|in:all,individual,bulk,competition','questions.*.options'=>'nullable|array|max:20','questions.*.options.*'=>'required|string|max:250','questions.*.min_length'=>'nullable|integer|min:0|max:2000','questions.*.max_length'=>'nullable|integer|min:1|max:2000','questions.*.min_choices'=>'nullable|integer|min:1|max:20','questions.*.max_choices'=>'nullable|integer|min:1|max:20','questions.*.answer_format'=>'nullable|in:text,number,date,email','questions.*.min_value'=>'nullable|string|max:30','questions.*.max_value'=>'nullable|string|max:30','questions.*.matrix_rows'=>'nullable|array|min:2|max:10','questions.*.matrix_rows.*'=>'required|string|max:250','questions.*.section_title'=>'nullable|string|max:120','questions.*.help_text'=>'nullable|string|max:500','questions.*.scale_labels'=>'nullable|array|min:2|max:10','questions.*.scale_labels.*'=>'required|string|max:100','expected_version'=>'required|integer|min:0','confirmed'=>'accepted']);
        foreach($v['questions'] as &$q){
            $q['configuration']=['audience'=>$q['audience']??'all'];
            foreach(['section_title','help_text'] as $field) if(isset($q[$field])&&trim($q[$field])!=='') $q['configuration'][$field]=trim($q[$field]);
            if(in_array($q['type'],['single_choice','multiple_choice'],true)){
                $q['options']=array_values(array_map('trim',$q['options']??[]));
                abort_unless(count($q['options'])>=2 && count(array_unique($q['options']))===count($q['options']) && !in_array('',$q['options'],true),422,'Enter at least two different answer choices.');
                $q['configuration']['options']=$q['options'];
                if($q['type']==='multiple_choice'){
                    $min=(int)($q['min_choices']??1);$max=(int)($q['max_choices']??count($q['options']));
                    abort_unless($min<=$max&&$max<=count($q['options']),422,'Choice limits must fit the number of answer choices.');
                    $q['configuration']+=['min_choices'=>$min,'max_choices'=>$max];
                }
            }elseif(in_array($q['type'],['scale','matrix'],true)){
                $labels=array_values(array_map('trim',$q['scale_labels']??['Poor','Fair','Satisfactory','Very Satisfactory','Excellent']));
                abort_unless(count($labels)>=2&&count($labels)<=10&&!in_array('',$labels,true)&&count(array_unique($labels))===count($labels),422,'Enter two to ten different scale labels.');
                $q['configuration']+=['min'=>1,'max'=>count($labels),'labels'=>$labels];
                if($q['type']==='matrix'){
                    $rows=$q['matrix_rows']??[];
                    abort_unless(\App\Services\EvaluationMatrix::validRows($rows),422,'Enter two to ten different rating statements.');
                    $q['configuration']['matrix_rows']=array_map('trim',$rows);
                    $q['type']='scale'; // Existing database type; versioned configuration identifies a matrix.
                }
            }else{
                $limit=$q['type']==='short_text'?255:2000;
                $min=(int)($q['min_length']??0);$max=(int)($q['max_length']??$limit);
                abort_unless($min<=$max&&$max<=$limit,422,'Text length limits must fit the answer type.');
                $q['configuration']+=['min_length'=>$min,'max_length'=>$max];
                if($q['type']==='short_text'){
                    $format=$q['answer_format']??'text';
                    $q['configuration']['answer_format']=$format;
                    if(in_array($format,['date','number'],true)){
                        $minValue=$q['min_value']??null;$maxValue=$q['max_value']??null;
                        foreach([$minValue,$maxValue] as $bound){
                            abort_if($bound!==null&&!($format==='date'?\App\Services\EvaluationTextAnswer::validDate($bound):\App\Services\EvaluationTextAnswer::validNumber($bound)),422,'Enter valid answer limits.');
                        }
                        abort_if($minValue!==null&&$maxValue!==null&&($format==='date'?strcmp($minValue,$maxValue)>0:\App\Services\EvaluationTextAnswer::compareNumbers($minValue,$maxValue)>0),422,'Minimum answer must not exceed maximum answer.');
                        $q['configuration']+=array_filter(['min_value'=>$minValue,'max_value'=>$maxValue],fn($value)=>$value!==null);
                    }
                }

            }
        }unset($q);
        foreach(['individual','bulk'] as $kind){
            abort_unless(collect($v['questions'])->contains(fn($q)=>in_array($q['audience']??'all',['all',$kind],true)),422,'Include at least one question for both individual and bulk attendees.');
        }
        DB::transaction(function()use($r,$v,$edition){
            $this->lockActor($r);abort_unless($r->user()->can('mritcong.admin'),403);$e=$this->configurationEdition($r,$edition,true);abort_unless($e,409);
            $old=$this->version($e->id);abort_unless((int)($old?->version??0)===(int)$v['expected_version'],409,'Questionnaire changed. Reload.');
            $next=(int)DB::table('evaluation_versions')->where('congress_edition_id',$e->id)->max('version')+1;
            if($old)DB::table('evaluation_versions')->where('id',$old->id)->update(['status'=>'retired','retired_at'=>now(),'updated_at'=>now()]);
            $id=DB::table('evaluation_versions')->insertGetId(['congress_edition_id'=>$e->id,'version'=>$next,'title'=>$v['title'],'instructions'=>$v['instructions']??null,'status'=>'published','created_by'=>$r->user()->id,'published_by'=>$r->user()->id,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            foreach($v['questions'] as $i=>$q)DB::table('evaluation_questions')->insert(['evaluation_version_id'=>$id,'question_key'=>'q'.($i+1),'prompt'=>$q['prompt'],'question_type'=>$q['type'],'is_required'=>(bool)($q['required']??true),'configuration'=>json_encode($q['configuration'],JSON_THROW_ON_ERROR),'sort_order'=>$i,'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,$e->id,'evaluation.publish','evaluation_version',$id,null);
        });\App\Services\WorkspaceNotice::success('Evaluation questionnaire published.');
        return back(303);
    }
    /** Same-person email correction, before or after entry. Never change occupant identity. */
    public function correctEmail(Request $r,int $participant) {
        $v=$r->validate(['email'=>'required|string|email:rfc|max:254|confirmed','expected_revision'=>'required|integer|min:0','reason'=>'required|string|min:10|max:1000','confirmed'=>'required|accepted']);
        $email=\App\Services\RegistrationEmailVerification::normalize($v['email']);
        abort_unless(filter_var($email,FILTER_VALIDATE_EMAIL)&&mb_strlen(trim($v['reason']))>=10,422,'Provide a valid email and verified identity evidence reference.');
        DB::transaction(function()use($r,$participant,$v,$email){
            $this->lockActor($r);$e=$this->current(true);abort_unless($e&&($r->user()->can('mritcong.admin')||$r->user()->can('mritcong.registration.manage',$e->id)),403);
            $reg=DB::table('registrations')->where('congress_edition_id',$e->id)->where('status','approved')->whereIn('id',DB::table('participants')->where('id',$participant)->select('registration_id'))->lockForUpdate()->first();abort_unless($reg,404);
            $p=DB::table('participants')->where('id',$participant)->where('registration_id',$reg->id)->where('status','active')->lockForUpdate()->first();abort_unless($p,404);
            abort_if(DB::table('evaluation_submissions')->where('participant_id',$p->id)->exists()||DB::table('certificates')->where('participant_id',$p->id)->exists()||DB::table('competition_members')->where('participant_id',$p->id)->whereNull('removed_at')->exists(),409,'This attendee has linked evaluation, certificate or competition records. Request separate review.');
            abort_if(DB::table('email_messages')->where('registration_id',$reg->id)->where(fn($q)=>$q->where('participant_id',$p->id)->orWhere(fn($q)=>$q->whereNull('participant_id')->where('recipient_type','individual')))->whereIn('status',['pending','retry_wait','sending','uncertain'])->exists(),409,'Resolve outstanding personal email delivery first.');
            $revision=(int)DB::table('participant_revisions')->where('participant_id',$p->id)->max('revision_number');
            abort_unless($revision===(int)$v['expected_revision'],409,'Attendee details changed. Reload the page.');
            abort_if($email===\App\Services\RegistrationEmailVerification::normalize((string)$p->email),422,'Enter a different email.');
            abort_if(DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')->where('r.congress_edition_id',$e->id)->whereIn('r.status',['pending','on_hold','approved'])->where('p.status','active')->where('p.id','<>',$p->id)->whereRaw('lower(btrim(p.email)) = ?',[$email])->exists(),422,'This email is already used by another attendee.');
            $identity=DB::table('attendee_identities')->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version)->first();
            $policy=app(\App\Services\RegistrationPrivacy::class)->resolve((int)$e->id,'participant');
            abort_unless($identity && $policy,409,'A current attendee ID and published privacy notice are required.');
            // Unlike a batch reference, the attendee ID binds the inbox proof to one exact occupant.
            $policyRevision=hash('sha256',implode('|',['tracking',$e->id,$policy->id,$policy->content_hash]));
            $proofRevision=hash('sha256',$policyRevision.'|'.$identity->attendee_code.'|'.$email);
            $proof=DB::table('registration_email_verifications')->where('congress_edition_id',$e->id)->where('kind','tracking')->where('email',$email)->where('revision',$proofRevision)->where('tracking_policy_id',$policy->id)->whereNotNull('tracking_acknowledged_at')->where('verified_at','>=',now()->subMinutes(10))->where('verified_at','>=',$p->updated_at)->where('verified_at','<=',now())->orderByDesc('verified_at')->lockForUpdate()->first();
            if(!$proof || DB::table('participant_revisions')->where('participant_id',$p->id)->where('reason','like','%Verified tracking proof: '.$proof->ticket_key.'%')->exists())throw \Illuminate\Validation\ValidationException::withMessages(['email'=>'Ask the same attendee to verify the new email with their attendee ID on Track registration within the last 10 minutes.']);
            $before=['full_name'=>$p->full_name,'email'=>$p->email?strtolower($p->email):null,'contact_number'=>$p->contact_number,'role'=>$p->role,'role_detail'=>$p->role_detail]+array_filter(['education_level'=>$p->education_level,'program'=>$p->program,'year_level'=>$p->year_level],fn($value)=>$value!==null);
            $after=array_replace($before,['email'=>$email]);$now=now();
            DB::table('participant_revisions')->insert(['participant_id'=>$p->id,'registration_id'=>$reg->id,'revision_number'=>$revision+1,'kind'=>'correction','previous_occupant_version'=>$p->occupant_version,'new_occupant_version'=>$p->occupant_version,'before_values'=>json_encode($before,JSON_THROW_ON_ERROR),'after_values'=>json_encode($after,JSON_THROW_ON_ERROR),'reason'=>trim($v['reason'])."\nVerified tracking proof: ".$proof->ticket_key,'changed_by'=>$r->user()->id,'occurred_at'=>$now]);
            DB::table('participant_access_credentials')->where('participant_id',$p->id)->whereNull('revoked_at')->update(['revoked_at'=>$now,'revoked_by'=>$r->user()->id,'revocation_reason'=>'Verified email correction']);
            DB::table('participants')->where('id',$p->id)->update(['email'=>$email,'updated_at'=>$now]);
            if($p->bulk_verification_required)DB::table('participants')->where('id',$p->id)->update(['bulk_email_verified_at'=>$now]);
            if($reg->kind==='individual')DB::table('registrations')->where('id',$reg->id)->update(['contact_email'=>$email,'updated_at'=>$now]);
            // A personal QR may already have reached the wrong inbox. Rotate it without changing the attendee ID.
            $old=DB::table('qr_credentials')->where('registration_id',$reg->id)->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version)->whereNull('revoked_at')->lockForUpdate()->first();
            if($old){
                DB::table('qr_credentials')->where('id',$old->id)->update(['revoked_at'=>$now,'revoked_by'=>$r->user()->id,'revocation_reason'=>'Verified email correction']);
                if(!$old->expires_at || CarbonImmutable::parse($old->expires_at)->gt($now)){
                    $newId=app(IndividualAttendance::class)->issuePersonal($reg,DB::table('participants')->where('id',$p->id)->sole(),(int)$r->user()->id);
                    if($old->expires_at)DB::table('qr_credentials')->where('id',$newId)->update(['expires_at'=>$old->expires_at]);
                }
            }
            // No automatic mail. Staff can explicitly send the current QR through Attendee Registry.
            $this->audit($r,$e->id,'evaluation.attendee_email_corrected','participant',$p->id,'Verified evidence recorded in restricted participant history.');
        },3);
        \App\Services\WorkspaceNotice::success('Email corrected. The attendee ID and attendance were kept. Review the current QR and send it separately if eligible.');return back(303);
    }
    public function issue(Request $r,int $participant) { abort(410,'Use the shared evaluation page and verify your email.'); }
    private function eligibility(Request $r,object $e): ?array { return \App\Services\EvaluationEmailAccess::eligibility($r,$e); }
    public function show(Request $r) {
        $e=$this->current();$eligible=$e?$this->eligibility($r,$e):null;$v=$e?$this->version($e->id):null;
        $submission=$eligible?\App\Services\CertificateDeliveryAddress::submission($eligible[1]):null;$done=(bool)$submission;
        $ready=$eligible&&$v&&$this->open($e)&&!$done;
        $certificateReady=$done&&DB::table('certificates')->where('participant_id',$eligible[1]->id)->where('occupant_version',$eligible[1]->occupant_version)->where('status','issued')->whereNull('revoked_at')->exists();
        return $this->noStore(response()->view('public.evaluation',['privacyPolicy'=>\App\Services\EvaluationEmailAccess::policy($e),'challengeEmail'=>$r->session()->get(\App\Services\EvaluationEmailAccess::SESSION)['email']??null,'edition'=>$e?->title,'version'=>$ready?$v:null,'questions'=>$ready?$this->applicableQuestions($v,$eligible[1]):[],'done'=>$done,'deliveryEmail'=>$submission?->certificate_delivery_email,'registeredEmailVerified'=>$eligible?\App\Services\CertificateDeliveryAddress::registeredEmailVerified($eligible[1]):false,'deliveryVerified'=>(bool)$submission?->certificate_delivery_verified_at,'certificateReady'=>$certificateReady,'authorized'=>(bool)$eligible,'profile'=>$ready?['name'=>$eligible[1]->full_name,'email'=>$eligible[1]->email,'institution'=>DB::table('registrations')->where('id',$eligible[1]->registration_id)->value('institution_name_snapshot')]:null]));
    }
    public function access(Request $r) { abort(403,'Use the shared evaluation page and verify your email.'); }
    public function group(Request $r) { return $this->legacy($r); }
    public function groupAccess(Request $r) { abort(403,'Use the shared evaluation page and verify your own email.'); }
    public function groupExit(Request $r) { return $this->exit($r); }
    public function legacy(Request $r) { \App\Services\EvaluationEmailAccess::clear($r);return $this->noStore(redirect('/evaluation',303)); }
    public function requestCode(Request $r,\App\Services\EvaluationEmailAccess $access) {
        $v=$r->validate(['email'=>'required|string|email:rfc|max:254','privacy'=>'required|accepted','privacy_policy_id'=>'required|integer|min:1']);
        $access->request($r,$v['email'],(int)$v['privacy_policy_id']);
        return $this->noStore(redirect('/evaluation',303)->with('verification_notice','If your email belongs to an eligible attendee, a code will be sent. Check your inbox and spam folder. Contact the Registration Committee if you need help.'));
    }
    public function verifyCode(Request $r,\App\Services\EvaluationEmailAccess $access) {
        $code=$r->input('code');
        if(!is_string($code)||!preg_match('/\A[0-9]{6}\z/D',$code)||!$access->verify($r,$code))throw \Illuminate\Validation\ValidationException::withMessages(['code'=>'Incorrect, expired or unavailable code. Request a new code if needed.']);
        return $this->noStore(redirect('/evaluation',303));
    }
    public function exit(Request $r) { \App\Services\EvaluationEmailAccess::clear($r);$r->session()->regenerate();return $this->noStore(redirect('/evaluation',303)); }
    public function submit(Request $r) {
        $data=$r->validate(['version_id'=>'required|integer','answers'=>'sometimes|array|max:30','preferred_certificate_name'=>'nullable|string|max:255','certificate_delivery_email'=>'nullable|string|email:rfc|max:254|confirmed']);
        $completed=DB::transaction(function()use($r,$data){
            $e=$this->current(true);abort_unless($e&&$this->open($e),403,'Evaluation is closed.');$eligible=$this->eligibility($r,$e);abort_unless($eligible,403);[$c,$p,$a]=$eligible;
            $r->validate(['final_agreement'=>'required|accepted']);
            abort_if(DB::table('evaluation_submissions')->where('participant_id',$p->id)->whereNull('voided_at')->exists(),409,'Evaluation already completed.');
            $v=$this->version($e->id);abort_unless($v&&(int)$v->id===(int)$data['version_id'],409,'Questionnaire changed. Reload.');
            $questions=$this->applicableQuestions($v,$p);$answers=[];$provided=$data['answers']??[];
            abort_unless($questions->isNotEmpty(),409,'No questionnaire is available for this attendee.');
            abort_unless(array_diff(array_keys($provided),$questions->pluck('id')->all())===[],422,'Answer only questions shown in your evaluation.');
            foreach($questions as $q){
                $answer=$provided[$q->id]??null;$cfg=json_decode($q->configuration??'{}',true);$options=$cfg['options']??[];
                if($q->question_type==='scale'&&isset($cfg['matrix_rows'])){
                    $ratings=\App\Services\EvaluationMatrix::normalize($answer,count($cfg['matrix_rows']),(int)($cfg['max']??5),(bool)$q->is_required);
                    abort_if($ratings===null,422,'Choose one listed rating for every statement, or leave an optional grid entirely blank.');
                    if($ratings!==[])$answers[$q->id]=$ratings;
                    continue;
                }
                $blank=$answer===null||(is_string($answer)&&trim($answer)==='')||($q->question_type==='multiple_choice'&&$answer===[]);
                if($blank){abort_if($q->is_required,422,'Answer every required question.');continue;}
                if($q->question_type==='multiple_choice'){
                    abort_unless(is_array($answer)&&array_is_list($answer)&&count($answer)>=max(1,(int)($cfg['min_choices']??1))&&count($answer)<=min(count($options),(int)($cfg['max_choices']??count($options))),422,'Choose the required number of listed answers.');
                    foreach($answer as $choice) abort_unless(is_string($choice)&&in_array($choice,$options,true),422,'Choose only listed answers.');
                    abort_unless(count(array_unique($answer))===count($answer),422,'Choose each answer only once.');
                }else{
                    abort_unless(is_string($answer)&&trim($answer)!==''&&mb_strlen($answer)<=2000,422,'Answer every question.');
                    if($q->question_type==='scale'){$max=min(10,(int)($cfg['max']??5));abort_unless(preg_match('/^(?:[1-9]|10)$/D',$answer)&&(int)$answer<=$max,422,'Choose a listed rating.');$answer=(int)$answer;}
                    elseif($q->question_type==='single_choice')abort_unless(in_array($answer,$options,true),422,'Choose a listed answer.');
                    elseif(in_array($q->question_type,['short_text','long_text'],true)){$limit=$q->question_type==='short_text'?255:2000;$length=mb_strlen(trim($answer));abort_unless($length>=(int)($cfg['min_length']??0)&&$length<=min($limit,(int)($cfg['max_length']??$limit)),422,'Answer length is outside the allowed range.');abort_unless(\App\Services\EvaluationTextAnswer::valid($answer,$cfg),422,'Enter a valid answer within the allowed format or range.');}
                    else abort(422,'Unsupported question type.');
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
