<?php

namespace App\Http\Controllers;

use App\Services\IndividualAttendance;
use App\Services\IndividualRegistration;
use App\Services\CompetitionReportScope;
use App\Services\ReportColumns;
use App\Services\ReportWorkbook;
use Illuminate\Support\Facades\Storage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class CompetitionController extends Controller
{
    use ApprovedCompetitionAmendments;

    private const AGREEMENT='mritcong.competition.agreement';
    private function current(bool $lock=false): ?object { return app(IndividualAttendance::class)->current($lock); }
    private function staff(Request $r,?object $e,string $ability): void { abort_unless($e?$r->user()->can('mritcong.'.$ability,$e->id):$r->user()->can('mritcong.admin'),403); }
    private function actor(Request $r): object { $u=DB::table('users')->where('id',$r->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();abort_unless($u,403);return $u; }
    private function versions(int $edition) { return DB::table('competition_versions as v')->join('competitions as c','c.id','=','v.competition_id')->where('v.congress_edition_id',$edition)->where('c.congress_edition_id',$edition)->where('c.is_active',true)->where('v.status','published')->select('v.*'); }
    private function supported(object $v): bool { return $v->fee_centavos!==null&&(int)$v->fee_centavos>=0&&(int)$v->fee_centavos<=9999999&&in_array($v->fee_basis,['per_entry','per_contestant'],true)&&in_array($v->coach_mode,['none','separate','counted'],true)&&($v->coach_mode!=='none'||!$v->coach_required)&&($v->coach_mode!=='counted'||($v->format==='team'&&(int)$v->max_members>=2))&&empty($v->eligibility_rules)&&empty($v->form_fields)&&$this->requirements($v)!==null&&!blank($v->mechanics)&&!blank($v->registration_terms)&&!blank($v->no_refund_policy)&&(int)$v->min_members>=1&&(int)$v->max_members<=50; }
    private const REQUIREMENTS=['document','image','spreadsheet','drive_video'];
    private function requirementKind(string $key): ?string {
        return preg_match('/\A(document|image|spreadsheet|drive_video)(?:_[1-9][0-9]{0,5})?\z/D', $key, $m) ? $m[1] : null;
    }
    private function requirements(object $v): ?array {
        if(empty($v->submission_requirements))return [];
        $items=json_decode($v->submission_requirements,true);
        if(!is_array($items))return null;
        if(array_is_list($items))return count($items)===count(array_unique(array_filter($items,'is_string')))&&!array_diff($items,self::REQUIREMENTS)?$items:null;
        if(count($items)>18)return null;
        foreach(array_keys($items) as $key)if(!is_string($key)||!$this->requirementKind($key))return null;
        foreach($items as $name)if(!is_string($name)||trim($name)===''||mb_strlen($name)>120)return null;
        return array_keys($items);
    }
    private function requirementLabels(object $v): array {
        $defaults=['document'=>'Supporting document','image'=>'Supporting image','spreadsheet'=>'Supporting spreadsheet','drive_video'=>'Google Drive link'];
        $items=json_decode($v->submission_requirements??'[]',true);
        return array_replace($defaults,is_array($items)&&!array_is_list($items)&&$this->requirements($v)!==null?$items:[]);
    }
    private function drive(string $url): bool {
        return preg_match('~\Ahttps://drive\.google\.com/file/d/[A-Za-z0-9_-]{10,200}/view(?:\?usp=(?:sharing|drive_link))?\z~D',$url)===1;
    }
    private function supportingBytes(\Illuminate\Http\UploadedFile $file,string $kind,object $s): array {
        if($kind==='spreadsheet'){
            $bytes=file_get_contents($file->getRealPath());$ext=strtolower($file->getClientOriginalExtension());
            if(!$bytes||strlen($bytes)>min(1024*1024,(int)$s->roster_max_bytes))throw ValidationException::withMessages(['spreadsheet'=>'Spreadsheet exceeds the supported size.']);
            if($ext==='ods') { $parsed=\App\Services\OdsRoster::read($bytes,null,true);foreach($parsed['worksheets'] as $sheet)\App\Services\OdsRoster::read($bytes,(int)$sheet['id'],true);return [$bytes,'application/vnd.oasis.opendocument.spreadsheet','ods']; }
            if($ext==='xlsx') { $parsed=\App\Services\XlsxRoster::read($bytes,null,true);foreach($parsed['worksheets'] as $sheet)\App\Services\XlsxRoster::read($bytes,(int)$sheet['id'],true);return [$bytes,'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','xlsx']; }
            if(!in_array($ext,['csv','tsv','txt'],true))throw ValidationException::withMessages(['spreadsheet'=>'Upload a plain CSV, TSV, tab-delimited TXT, XLSX or ODS.']);
            try {$text=\App\Services\DelimitedSpreadsheet::text($bytes);}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['spreadsheet'=>$e->getMessage()]);}
            $delimiter=\App\Services\DelimitedSpreadsheet::delimiter($text,$ext);
            $f=fopen('php://temp','w+');fwrite($f,$text);rewind($f);$count=0;try{while(($row=fgetcsv($f,0,$delimiter,'"',''))!==false){if(++$count>501||count($row)>30)throw ValidationException::withMessages(['spreadsheet'=>'Spreadsheet exceeds 501 rows or 30 columns.']);foreach($row as $cell)if(preg_match('/^\s*[=+@-]/u',(string)$cell))throw ValidationException::withMessages(['spreadsheet'=>'Formula-like cells are not permitted.']);}}finally{fclose($f);}return [$bytes,$ext==='csv'?'text/csv':'text/tab-separated-values',$ext];
        }
        $limit=$kind==='image'?(int)$s->image_max_bytes:(int)$s->supporting_document_max_bytes;
        [$bytes,$mime,$ext]=$this->receiptBytes($file,(object)['receipt_max_bytes'=>$limit]);
        if(($kind==='image'&&!in_array($ext,['png','jpg','gif','bmp','webp','avif','tif','heic'],true))||($kind==='evidence'&&$ext!=='pdf'))throw ValidationException::withMessages([$kind=>$kind==='image'?'Upload a valid JPEG, PNG, GIF, BMP, WebP, AVIF, TIFF or HEIC/HEIF image.':'Upload the required document as PDF.']);
        return [$bytes,$mime,$ext];
    }
    private function privateSubmissionValid(?object $f): bool {
        if(!$f||$f->disk!=='local'||!preg_match('/\Acompetition-support\/[a-f0-9-]{36}\.(pdf|png|jpg|gif|bmp|webp|avif|tif|heic|csv|tsv|txt|xlsx|ods)\z/D',$f->storage_path??'')||!Storage::disk('local')->exists($f->storage_path))return false;
        return hash_equals($f->sha256,hash('sha256',Storage::disk('local')->get($f->storage_path)));
    }
    private function saveSupporting(int $id,string $kind,\Illuminate\Http\UploadedFile $file,object $s,array &$paths,?int $actor,?string $fieldKey=null): array {
        [$bytes,$mime,$ext]=$this->supportingBytes($file,$kind,$s);$path='competition-support/'.Str::uuid().'.'.$ext;$paths[]=$path;
        if(!Storage::disk('local')->put($path,$bytes))throw ValidationException::withMessages([$kind=>'Private file storage failed.']);
        $fid=DB::table('competition_submissions')->insertGetId(['public_id'=>(string)Str::uuid(),'competition_registration_id'=>$id,'field_key'=>$fieldKey??$kind,'kind'=>$kind,'disk'=>'local','storage_path'=>$path,'original_name'=>Str::limit(basename($file->getClientOriginalName()),200,''),'mime_type'=>$mime,'size_bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'uploaded_by'=>$actor,'submitted_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);return [$fid,$path];
    }
    private function internal(Request $r,?object $e): bool {
        $internal=$r->is('manage/competitions/internal','manage/competitions/internal/*');if($internal)abort_unless($e&&$r->user()?->can('mritcong.competition.manage',$e->id),403);return $internal;
    }
    private function methods(int $setting) {
        return \App\Services\PaymentMethods::available($setting);
    }
    private function due(object $v,int $n): int { return (int)$v->fee_centavos*($v->fee_basis==='per_contestant'?$n:1); }
    private function receiptValid(?object $file): bool {
        if(!$file||$file->kind!=='receipt'||$file->disk!=='local'||!preg_match('/\Acompetition-receipts\/[a-f0-9-]{36}\.(pdf|png|jpg|gif|bmp|webp|avif|tif|heic)\z/D',$file->storage_path??'')||!Storage::disk('local')->exists($file->storage_path))return false;
        return hash_equals($file->sha256,hash('sha256',Storage::disk('local')->get($file->storage_path)));
    }
    private function receiptBytes(\Illuminate\Http\UploadedFile $receipt,object $s): array {
        $bytes=file_get_contents($receipt->getRealPath());$mime=$receipt->getMimeType();
        if($bytes===false||strlen($bytes)<1||strlen($bytes)>min((int)$s->receipt_max_bytes,5*1024*1024))throw ValidationException::withMessages(['receipt'=>'Receipt is too large or unreadable.']);
        if($mime==='application/pdf'&&str_starts_with($bytes,'%PDF-')&&str_contains(substr($bytes,-2048),'%%EOF'))$ext='pdf';
        else{[$mime,$ext]=\App\Services\RasterUploads::identify($bytes);}
        return [$bytes,$mime,$ext];
    }
    private function validSize(object $v,int $contestants,int $coaches): bool {
        if($contestants<1||$coaches>1||($v->coach_mode==='none'&&$coaches!==0)||($v->coach_required&&$coaches!==1))return false;
        $size=$contestants+($v->coach_mode==='counted'?$coaches:0);
        return $size>=(int)$v->min_members&&$size<=(int)$v->max_members&&($v->format!=='individual'||$contestants===1);
    }
    private function during($opens,$closes): bool { return $opens&&$closes&&now()->gte(CarbonImmutable::parse($opens))&&now()->lt(CarbonImmutable::parse($closes)); }
    private function policy(int $edition,string $audience): ?object {
        return app(\App\Services\RegistrationPrivacy::class)->resolve($edition,$audience);
    }
    private function config(?object $e,?int $version=null,bool $internal=false): ?array {
        if(!$e||(!$internal&&app()->isProduction()&&str_starts_with($e->slug,'qa-'))||!$e->congress_date||$e->congress_date<CarbonImmutable::now('Asia/Manila')->toDateString())return null;
        $s=DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->first();
        if(!$s||(!$s->automatic_registration&&($internal?!$s->internal_competition_enabled:(!$s->public_competition_enabled||!$this->during($s->competition_opens_at,$s->competition_closes_at)))))return null;
        $p=$this->policy($e->id,'participant');$rep=$this->policy($e->id,'representative');
        if(!$p||!$rep)return null;
        $questions=\App\Services\RegistrationQuestions::forScope($s->participant_fields,'competition');if($questions===null)return null;
        $methods=$this->methods($s->id);$versions=$this->versions($e->id)->orderBy('v.title')->get()->filter(fn($v)=>$this->supported($v)&&((int)$v->fee_centavos===0||$methods->isNotEmpty())&&($internal||$this->during($v->registration_opens_at,$v->registration_closes_at)))->values();
        if(!$version)return ['edition'=>$e,'setting'=>$s,'privacy'=>$p,'representative'=>$rep,'versions'=>$versions];
        $v=$versions->firstWhere('id',$version);if(!$v)return null;
        return ['edition'=>$e,'setting'=>$s,'privacy'=>$p,'representative'=>$rep,'version'=>$v,'methods'=>$methods,'requirements'=>$this->requirements($v),'requirement_labels'=>$this->requirementLabels($v),'questions'=>$questions,'revision'=>$this->revision($s,$v,$p,$rep)];
    }
    public function publicAvailable(?object $edition): bool {
        $config=$this->config($edition);
        return $config!==null && $config['versions']->isNotEmpty();
    }
    public function publicVersionIds(?object $edition): array
    {
        $config = $this->config($edition);
        return $config ? $config['versions']->map(fn ($v) => (int) $v->id)->all() : [];
    }
    private function revision(object $s,object $v,object $p,object $rep): string { return hash('sha256',json_encode([$s->id,$v->id,$p->id,$p->content_hash,$rep->id,$rep->content_hash,(int)$v->fee_centavos,$v->fee_basis,hash('sha256',$v->registration_terms),hash('sha256',$v->no_refund_policy),hash('sha256',$v->mechanics),$v->submission_requirements],JSON_THROW_ON_ERROR)); }
    private function eligible(int $edition) { return DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')->leftJoin('attendee_identities as ai',function($j){$j->on('ai.participant_id','=','p.id')->on('ai.occupant_version','=','p.occupant_version');})->where('r.congress_edition_id',$edition)->where('r.status','approved')->where('p.status','active')->select(['p.id','p.full_name','p.occupant_version','p.registration_id','p.participant_code','ai.attendee_code','r.reference_code','r.institution_id','r.institution_name_snapshot']); }
    private function audit(?int $actor,int $edition,string $action,string $subject,int $id,?string $reason=null):void { DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$edition,'actor_type'=>$actor?'personnel':'public','actor_user_id'=>$actor,'actor_role'=>$actor?(DB::table('users')->where('id',$actor)->value('account_type')==='super_admin'?'super_admin':'competition_committee'):null,'module'=>'competition','action'=>$action,'subject_type'=>$subject,'subject_id'=>(string)$id,'result'=>'success','reason'=>$reason,'occurred_at'=>now()]); }
    private function entryFilters(Request $r): array {
        $filters=\App\Services\ManagementList::filters($r,['pending','on_hold','approved','rejected','cancelled']);
        foreach(['competition','institution'] as $key){
            $value=$r->query($key,'');
            abort_unless(is_string($value)&&($value===''||filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])!==false),422,'Invalid competition filter.');
            $filters[$key]=$value;
        }
        return $filters;
    }
    private function entryQuery(object $e,array $filters): \Illuminate\Database\Query\Builder {
        $query=DB::table('competition_registrations as r')->join('competition_versions as v','v.id','=','r.competition_version_id')->where('r.congress_edition_id',$e->id)->orderByDesc('r.id');
        if($filters['competition']!=='')$query->where('r.competition_id',$filters['competition']);
        if($filters['institution']!=='')$query->where('r.institution_id',$filters['institution']);
        return \App\Services\ManagementList::apply($query,$filters,['r.reference_code','r.team_name','v.title','r.institution_name_snapshot'],"coalesce(r.team_name,v.title)",'r.id',fn($q,$s)=>$q->where('r.status',$s),fn($q,$needle)=>$q->orWhereExists(DB::table('competition_members as cm')->whereColumn('cm.competition_registration_id','r.id')->whereNull('cm.removed_at')->whereRaw('strpos(lower(cm.full_name_snapshot), ?) > 0',[$needle])));
    }
    public function index(Request $r, ?int $edition=null) {
        $admin=$r->user()->can('mritcong.admin');
        if($edition!==null){abort_unless($admin,403);$e=DB::table('congress_editions')->where('id',$edition)->whereIn('status',['draft','published'])->first();abort_unless($e,404);}
        else{$e=$this->current();if($admin)return redirect($e?'/admin/congress-editions/'.$e->id.'/competitions':'/admin/congress-editions');$this->staff($r,$e,'competition.view');}
        $manage=$edition===null&&$e&&$r->user()->can('mritcong.competition.manage',$e->id);$search=$r->query('search')??'';abort_unless(is_string($search)&&mb_strlen($search)<=100,422);$search=trim($search);
        $filters=$this->entryFilters($r);
        $versions=$e?$this->versions($e->id)->orderBy('v.title')->get(['v.id','v.competition_id','v.title','v.version','v.format','v.min_members','v.max_members','v.fee_centavos','v.fee_basis','v.entry_capacity','v.registration_opens_at','v.registration_closes_at','v.mechanics','v.registration_terms','v.no_refund_policy','v.coach_mode','v.coach_required','v.eligibility_rules','v.form_fields','v.submission_requirements']):collect();
        $entries=$manage?$this->entryQuery($e,$filters)->paginate(25,['r.id','r.reference_code','r.team_name','r.institution_name_snapshot','r.status','r.updated_at','r.congress_edition_id','r.amount_due_centavos','r.additional_fields','v.title',DB::raw("(SELECT verified_at FROM registration_email_verifications ev WHERE ev.ticket_key=r.public_id AND ev.congress_edition_id=r.congress_edition_id AND ev.kind='competition' AND ev.email=lower(r.contact_email)) AS registration_email_verified_at")])->withQueryString():null;
        if($entries)$entries->getCollection()->transform(function($entry){$entry->custom_answers=json_decode($entry->additional_fields??'{}',true)['custom_answers']??[];unset($entry->additional_fields);$entry->amendments=$this->amendmentPresentation($entry);$entry->payment=DB::table('competition_payment_claims as c')->leftJoin('edition_payment_methods as m','m.id','=','c.edition_payment_method_id')->where('c.competition_registration_id',$entry->id)->orderBy('c.id')->first(['c.id','c.status','c.submitted_reference','c.submitted_amount_centavos','m.provider_name','m.account_name','m.account_number']);$entry->verified_centavos=(int)DB::table('competition_payment_allocations as a')->join('payment_transactions as t','t.id','=','a.payment_transaction_id')->where('a.competition_registration_id',$entry->id)->whereNull('a.reversed_at')->where('t.status','verified')->sum('a.amount_centavos');$entry->source=DB::table('competition_registrations')->where('id',$entry->id)->value('source');$entryVersion=DB::table('competition_versions as cv')->join('competition_registrations as cr','cr.competition_version_id','=','cv.id')->where('cr.id',$entry->id)->first(['cv.submission_requirements']);$names=$entryVersion?$this->requirementLabels($entryVersion):[];$entry->submissions=DB::table('competition_submissions')->where('competition_registration_id',$entry->id)->where('kind','<>','receipt')->whereNull('superseded_at')->get(['id','field_key','kind','original_name','external_url','review_status','mime_type'])->map(function($file)use($names){$file->label=$this->correctionEvidence($file)?'Roster correction authorization':(str_starts_with($file->field_key,'amendment_authorization_')?'Approved-entry amendment authorization':($names[$file->field_key]??'Supporting evidence'));return $file;});$roster=DB::table("competition_members")->where("competition_registration_id",$entry->id)->whereNull("removed_at")->orderBy("position")->orderBy("id")->get();$entry->roster_revision=$this->rosterRevision($entry,$roster);$entry->roster_history=DB::table("audit_logs as a")->leftJoin("users as u","u.id","=","a.actor_user_id")->where("a.congress_edition_id",$entry->congress_edition_id)->where("a.subject_type","competition_registration")->where("a.subject_id",(string)$entry->id)->where("a.action","competition.roster_corrected")->orderByDesc("a.id")->get(["a.id","a.reason","a.occurred_at","u.name as actor"])->map(function($h){$h->occurred_at=CarbonImmutable::parse($h->occurred_at)->toIso8601String();return $h;});$entry->roster_members=$roster->map(fn($m)=>["id"=>$m->id,"name"=>$m->full_name_snapshot,"role"=>$m->member_role])->values();$entry->members=DB::table('competition_members as cm')->leftJoin('competition_attendee_identities as ci','ci.competition_member_id','=','cm.id')->where('cm.competition_registration_id',$entry->id)->whereNull('cm.removed_at')->orderBy('cm.position')->get(['cm.full_name_snapshot','cm.member_role','ci.attendee_code'])->map(fn($m)=>$m->full_name_snapshot.' ('.$m->member_role.')'.($m->attendee_code?' · '.$m->attendee_code:''))->values();return $entry;});
        $people=$manage&&$search!==''?$this->eligible($e->id)->where(fn($q)=>$q->whereRaw('lower(p.full_name) LIKE ?',['%'.mb_strtolower($search).'%'])->orWhere('r.reference_code',$search)->orWhere('ai.attendee_code',strtoupper($search)))->orderBy('p.full_name')->limit(30)->get(['p.id','p.full_name','p.participant_code','ai.attendee_code','r.reference_code','r.institution_name_snapshot']):[];
        return Inertia::render('admin/competitions',['configurationEditionId'=>$edition,'edition'=>$e?->title,'automaticRegistration'=>$e?(bool)DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->value('automatic_registration'):false,'admin'=>$admin,'manage'=>(bool)$manage,'versions'=>$versions->map(fn($v)=>['id'=>$v->id,'competition_id'=>$v->competition_id,'title'=>$v->title,'version'=>$v->version,'format'=>$v->format,'min_members'=>$v->min_members,'max_members'=>$v->max_members,'fee_centavos'=>(int)$v->fee_centavos,'fee_basis'=>$v->fee_basis,'supported'=>$this->supported($v),'coach_mode'=>$v->coach_mode,'coach_required'=>(bool)$v->coach_required,'entry_capacity'=>$v->entry_capacity,'opens'=>$v->registration_opens_at?CarbonImmutable::parse($v->registration_opens_at)->setTimezone('Asia/Manila')->format('Y-m-d\TH:i'):'','closes'=>$v->registration_closes_at?CarbonImmutable::parse($v->registration_closes_at)->setTimezone('Asia/Manila')->format('Y-m-d\TH:i'):'','mechanics'=>$v->mechanics,'terms'=>$v->registration_terms,'refund'=>$v->no_refund_policy,'requirements'=>$this->requirements($v)??[],'requirement_labels'=>$this->requirementLabels($v)]),'entries'=>$entries,'listFilters'=>$filters,'entryInstitutions'=>$manage?DB::table('competition_registrations')->where('congress_edition_id',$e->id)->groupBy('institution_id')->selectRaw('institution_id as id, min(institution_name_snapshot) as name')->orderBy('name')->get():[],'entryCategories'=>$manage?DB::table('competition_versions')->where('congress_edition_id',$e->id)->orderByDesc('version')->get(['competition_id as id','title as name'])->unique('id')->sortBy('name')->values():[],'finance'=>['due'=>$manage?(int)DB::table('competition_registrations')->where('congress_edition_id',$e->id)->whereIn('status',['pending','on_hold','approved'])->sum('amount_due_centavos'):0,'verified'=>$manage?(int)DB::table('competition_payment_allocations as a')->join('payment_transactions as t','t.id','=','a.payment_transaction_id')->where('a.congress_edition_id',$e->id)->whereNull('a.reversed_at')->where('t.status','verified')->sum('a.amount_centavos'):0],'internal_enabled'=>$manage&&$e&&$this->config($e,null,true)!==null,'people'=>$people,'search'=>$search,'csrf'=>csrf_token()]);
    }
    public function publish(Request $r, ?int $edition=null) {
        if($r->boolean('unified_rules')){
            $notice=app(\App\Services\RegistrationPrivacy::class)->unified();
            if(!app(\App\Services\RegistrationPrivacy::class)->valid($notice))throw ValidationException::withMessages(['terms'=>'Publish the Public Privacy Notice first.']);
            $r->merge(['terms'=>$notice->content,'refund'=>$notice->content]);
            if(!$r->filled('opens'))throw ValidationException::withMessages(['opens'=>'Enter this competition’s opening time.']);
        }
        $v=$r->validate(['title'=>'required|string|max:200','competition_id'=>'nullable|integer|min:1','expected_version'=>'required|integer|min:0','format'=>'required|in:individual,team','min_members'=>'required|integer|min:1|max:50','max_members'=>'required|integer|min:1|max:50|gte:min_members','entry_capacity'=>'nullable|integer|min:1|max:10000','opens'=>'nullable|date_format:Y-m-d\TH:i','closes'=>'required|date_format:Y-m-d\TH:i','mechanics'=>'required|string|max:20000','terms'=>'required|string|max:20000','refund'=>'required|string|max:20000','coach_mode'=>'sometimes|in:none,separate,counted','coach_required'=>'sometimes|boolean','fee_amount'=>['nullable','regex:/^\d{1,5}(?:\.\d{1,2})?$/D'],'fee_basis'=>'sometimes|in:per_entry,per_contestant','requirements'=>'sometimes|array|max:18','requirements.*'=>['required','string','distinct','regex:/\A(document|image|spreadsheet|drive_video)(?:_[1-9][0-9]{0,5})?\z/D'],'requirement_labels'=>'sometimes|array|max:18','requirement_labels.*'=>'nullable|string|max:120','free_confirmed'=>'accepted','confirmed'=>'accepted']);
        if(array_key_exists('requirement_labels',$v)){
            $named=[];
            foreach($v['requirements']??[] as $kind){
                $name=trim($v['requirement_labels'][$kind]??'');
                if($name===''||preg_match('/[\x00-\x1f\x7f]/u',$name))throw ValidationException::withMessages(['requirement_labels.'.$kind=>'Enter a name for this submission.']);
                $named[$kind]=$name;
            }
            $v['named_requirements']=$named;
        }
        if(!isset($v['named_requirements']) && array_diff($v['requirements']??[],self::REQUIREMENTS))throw ValidationException::withMessages(['requirements'=>'Enter a name for each submission.']);
        $v['fee_centavos']=IndividualRegistration::centavos((string)($v['fee_amount']??'0'));$v['fee_basis']=$v['fee_basis']??'per_entry';$v['coach_mode']=$v['coach_mode']??'none';$v['coach_required']=(bool)($v['coach_required']??false);
        if(($v['coach_mode']==='none'&&$v['coach_required'])||($v['coach_mode']==='counted'&&($v['format']!=='team'||(int)$v['max_members']<2)))throw ValidationException::withMessages(['coach_mode'=>'Choose compatible coach and member limits.']);
        if($v['format']==='individual'&&((int)$v['min_members']!==1||(int)$v['max_members']!==1))throw ValidationException::withMessages(['min_members'=>'Individual competitions require exactly one contestant.']);
        $closes=CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$v['closes'],'Asia/Manila');
        DB::transaction(function()use($r,$v,$closes,$edition){$u=$this->actor($r);abort_unless($u->account_type==='super_admin'&&$r->user()->can('mritcong.admin'),403);$e=$edition!==null?DB::table('congress_editions')->where('id',$edition)->whereIn('status',['draft','published'])->lockForUpdate()->first():$this->current(true);abort_unless($e,409);
            $setting=DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->first();
            if(!$setting && $e->status==='draft') $setting=DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','draft')->first();
            if($setting?->automatic_registration && empty($v['opens'])){
                $previousOpen=isset($v['competition_id'])?DB::table('competition_versions')->where('competition_id',$v['competition_id'])->where('congress_edition_id',$e->id)->where('status','published')->value('registration_opens_at'):null;
                $opens=$previousOpen?CarbonImmutable::parse($previousOpen):CarbonImmutable::now('Asia/Manila')->startOfMinute();
            }else{
                if(empty($v['opens']))throw ValidationException::withMessages(['opens'=>'Enter the registration opening time.']);
                $opens=CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$v['opens'],'Asia/Manila');
            }
            if($opens->gte($closes))throw ValidationException::withMessages(['closes'=>'Closing time must follow opening time.']);
            if(!$e->congress_date||$closes->toDateString()>$e->congress_date)throw ValidationException::withMessages(['closes'=>'Registration must close by the official congress date.']);
            if($v['fee_centavos']>0&&(!$setting||$this->methods($setting->id)->isEmpty()))throw ValidationException::withMessages(['fee_amount'=>'Configure an active payment method before enabling paid competitions.']);$now=now();$cid=$v['competition_id']??null;
            if($cid){$c=DB::table('competitions')->where('id',$cid)->where('congress_edition_id',$e->id)->lockForUpdate()->first();abort_unless($c,404);$prior=DB::table('competition_versions')->where('competition_id',$cid)->where('status','published')->first();abort_unless($prior&&(int)$prior->version===(int)$v['expected_version'],409);DB::table('competition_versions')->where('id',$prior->id)->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);$number=(int)$prior->version+1;}
            else{abort_unless((int)$v['expected_version']===0,409);$cid=DB::table('competitions')->insertGetId(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'slug'=>Str::slug($v['title']).'-'.Str::lower(Str::random(12)),'is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);$number=1;}
            $id=DB::table('competition_versions')->insertGetId(['competition_id'=>$cid,'congress_edition_id'=>$e->id,'version'=>$number,'title'=>$v['title'],'mechanics'=>$v['mechanics'],'format'=>$v['format'],'min_members'=>$v['min_members'],'max_members'=>$v['max_members'],'coach_mode'=>$v['coach_mode'],'coach_required'=>$v['coach_required'],'fee_centavos'=>$v['fee_centavos'],'fee_basis'=>$v['fee_basis'],'entry_capacity'=>$v['entry_capacity']??null,'registration_opens_at'=>$opens->utc(),'registration_closes_at'=>$closes->utc(),'submission_requirements'=>empty($v['requirements'])?null:json_encode($v['named_requirements']??array_values($v['requirements']),JSON_THROW_ON_ERROR),'registration_terms'=>$v['terms'],'no_refund_policy'=>$v['refund'],'status'=>'published','created_by'=>$u->id,'published_by'=>$u->id,'published_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);$this->audit($u->id,$e->id,'competition.published','competition_version',$id,null);
        });\App\Services\WorkspaceNotice::success('Competition details published.');
        return redirect($edition!==null?'/admin/congress-editions/'.$edition.'/competitions':'/manage/competitions');
    }
    public function issue(Request $r,int $participant) {
        $v=$r->validate(['version_id'=>'required|integer|min:1','member_role'=>'sometimes|in:contestant,coach','internal'=>'sometimes|boolean','confirmed'=>'accepted','reason'=>'required|string|max:1000']);
        $code=DB::transaction(function()use($r,$participant,$v){$u=$this->actor($r);$e=$this->current(true);abort_unless($e&&$r->user()->can('mritcong.competition.eligibility',$e->id),403);$internal=(bool)($v['internal']??false);$c=$this->config($e,(int)$v['version_id'],$internal);if($internal)abort_unless($r->user()->can('mritcong.competition.manage',$e->id),403);abort_unless($c,409);$role=$v['member_role']??'contestant';if($role==='coach'&&$c['version']->coach_mode==='none')throw ValidationException::withMessages(['member_role'=>'This competition does not accept coaches.']);$p=$this->eligible($e->id)->where('p.id',$participant)->first();abort_unless($p,404);$this->audit($u->id,$e->id,'competition.access_issued','participant',$participant,$v['reason']);return Crypt::encryptString(json_encode(['purpose'=>'competition-member','internal'=>$internal,'edition'=>$e->id,'version'=>$c['version']->id,'participant'=>$p->id,'role'=>$role,'occupant'=>$p->occupant_version,'exp'=>now()->addMinutes(30)->timestamp],JSON_THROW_ON_ERROR));});
        return response()->json(['code'=>$code])->header('Cache-Control','private, no-store');
    }
    /** Self-service is limited to one approved attendee registering themself in a solo, coach-free event. */
    private function ownContestant(object $edition, object $version, string $email): ?object
    {
        if ($version->format !== 'individual' || $version->coach_mode !== 'none' || (int) $version->min_members !== 1 || (int) $version->max_members !== 1) return null;
        $matches = $this->eligible($edition->id)->whereRaw('lower(trim(p.email)) = ?', [\App\Services\RegistrationEmailVerification::normalize($email)])->limit(2)->get();
        return $matches->count() === 1 ? $matches->first() : null;
    }
    public function verificationRevision(object $edition,array $ticket): bool {
        $c=$this->config($edition,(int)($ticket['version']??0),false);
        return $c && hash_equals($c['revision'],$ticket['revision']??'');
    }
    public function show(Request $r) {
        $e=$this->current();$internal=$this->internal($r,$e);$key=self::AGREEMENT.($internal?'.internal':'');$refKey='competition.reference'.($internal?'.internal':'');$base=$internal?'/manage/competitions/internal':'/register/competition';$c=$this->config($e,null,$internal);$ticket=$r->session()->get($key);$selected=$ticket?$this->config($e,(int)$ticket['version'],$internal):null;
        if(!$selected||(!$internal&&(int)($ticket['edition']??0)!==(int)($e->id??0))||($internal&&(int)($ticket['actor']??0)!==(int)$r->user()->id)||!hash_equals($selected['revision'],$ticket['revision']??'')||now()->timestamp>(int)($ticket['expires']??0)){$selected=null;$ticket=null;$r->session()->forget($key);}
        $proof=$selected&&!$internal?\App\Services\RegistrationEmailVerification::proof($ticket,$e,'competition'):null;
        if($selected&&!$internal&&!$proof)return redirect('/register/competition/email');
        // A homepage event link narrows the displayed choice, never bypasses consent,
        // eligibility, an active ticket, or the per-event registration window.
        $event = $r->validate(['event'=>'nullable|integer|min:1'])['event'] ?? null;
        if (!$selected && !$internal && $event !== null && $c) {
            $c['versions'] = $c['versions']->where('id', (int) $event)->values();
        }
        $own = $proof && $selected && !$internal ? $this->ownContestant($e,$selected['version'],$proof->email) : null;
        $ownCode = $own ? Crypt::encryptString(json_encode(['purpose'=>'competition-member','internal'=>false,'edition'=>$e->id,'version'=>$selected['version']->id,'participant'=>$own->id,'role'=>'contestant','occupant'=>$own->occupant_version,'exp'=>min((int)$ticket['expires'],now()->addMinutes(30)->timestamp),'self_ticket'=>$ticket['key']],JSON_THROW_ON_ERROR)) : null;
        return response()->view('public.competition-registration',['ownContestant'=>$own,'ownCode'=>$ownCode,'verifiedEmail'=>$proof?->email,'config'=>$c,'selected'=>$selected,'ticket'=>$ticket,'reference'=>$r->session()->get($refKey),'internal'=>$internal,'base'=>$base,'unifiedRulesByVersion'=>$c?$c['versions']->mapWithKeys(fn($v)=>[$v->id=>$c['privacy']->id === $c['representative']->id && $v->registration_terms === $c['privacy']->content && $v->no_refund_policy === $c['privacy']->content]):collect(),'revisions'=>$c?$c['versions']->mapWithKeys(fn($v)=>[$v->id=>$this->revision($c['setting'],$v,$c['privacy'],$c['representative'])]):[]])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
    public function paymentQr(Request $r,int $method) {
        $e=$this->current();$internal=$this->internal($r,$e);$ticket=$r->session()->get(self::AGREEMENT.($internal?'.internal':''));
        abort_unless($e&&$ticket&&now()->timestamp<=(int)($ticket['expires']??0)&&($internal?(int)($ticket['actor']??0)===(int)$r->user()->id:(int)($ticket['edition']??0)===(int)$e->id),404);
        $c=$this->config($e,(int)$ticket['version'],$internal);abort_unless($c&&hash_equals($c['revision'],$ticket['revision']??'')&&(int)$c['version']->fee_centavos>0,404);
        if(!$internal)abort_unless(\App\Services\RegistrationEmailVerification::proof($ticket,$e,'competition'),403);
        $selected=$c['methods']->firstWhere('id',$method);abort_unless(IndividualRegistration::hasPaymentQr($selected),404);$path=$selected->payment_qr_path;
        abort_unless(is_string($path)&&preg_match('/\Apayment-qr\/[a-f0-9-]{36}\.png\z/D',$path)&&Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->response($path,'payment-qr.png',['Content-Type'=>'image/png','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'],'inline');
    }
    public function acknowledge(Request $r) {
        $v=$r->validate(['version_id'=>'required|integer|min:1','revision'=>'required|string|size:64','privacy'=>'accepted','representative'=>'accepted','terms'=>'accepted','refund'=>'accepted','authority'=>'accepted']);$e=$this->current();$internal=$this->internal($r,$e);$key=self::AGREEMENT.($internal?'.internal':'');$refKey='competition.reference'.($internal?'.internal':'');$base=$internal?'/manage/competitions/internal':'/register/competition';$c=$this->config($e,(int)$v['version_id'],$internal);abort_unless($c&&hash_equals($c['revision'],$v['revision']),409);
        $r->session()->put($key,['edition'=>$e->id,'actor'=>$internal?$r->user()->id:null,'key'=>(string)Str::uuid(),'version'=>$c['version']->id,'revision'=>$c['revision'],'at'=>now()->timestamp,'expires'=>now()->addMinutes(30)->timestamp]);$r->session()->forget($refKey);return redirect($base);
    }
    public function store(Request $r) {
        $v=$r->validate(['additional_answers'=>'nullable|array|max:15','ticket_key'=>'required|uuid','team_name'=>'nullable|string|max:200','contact_name'=>'required|string|max:200','contact_email'=>'required|email:rfc|max:254','contact_number'=>'required|string|max:40','codes'=>'required|array|min:1|max:50','codes.*'=>'required|string|max:2048|distinct','coach_code'=>'nullable|string|max:2048','payment_method_id'=>'nullable|integer|min:1','payment_reference'=>'nullable|string|max:255','payment_amount'=>['nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],'receipt'=>'nullable|file|max:5120','document'=>'nullable|file|max:5120','image'=>'nullable|file|max:5120','spreadsheet'=>'nullable|file|max:1024','drive_video'=>'nullable|string|max:500','sharing_confirmed'=>'nullable|boolean','permissions_confirmed'=>'nullable|boolean','internal_reason'=>'nullable|string|max:1000','acknowledged_at'=>'nullable|date_format:Y-m-d\TH:i','evidence'=>'nullable|file|max:5120']);
        if (!\App\Services\WorkflowInput::contactNumber($v['contact_number'])) throw ValidationException::withMessages(['contact_number'=>'Enter a valid contact number.']);
        $total=0;foreach(['receipt','document','image','spreadsheet','evidence'] as $kind)if($r->hasFile($kind))$total+=$r->file($kind)->getSize();if($total>12*1024*1024)throw ValidationException::withMessages(['document'=>'All uploaded files combined must not exceed 12 MB.']);$e=$this->current();$internal=$this->internal($r,$e);$key=self::AGREEMENT.($internal?'.internal':'');$refKey='competition.reference'.($internal?'.internal':'');$base=$internal?'/manage/competitions/internal':'/register/competition';$ticket=$r->session()->get($key);abort_unless($ticket&&(!$internal||(int)($ticket['actor']??0)===(int)$r->user()->id)&&hash_equals($ticket['key'],$v['ticket_key'])&&now()->timestamp<=(int)$ticket['expires'],409);
        $path=null;$paths=[];try{$reference=DB::transaction(function()use($v,$ticket,$r,&$path,&$paths,$internal){$actor=$internal?$this->actor($r):null;$e=$this->current(true);if($internal)abort_unless($e&&$r->user()->can('mritcong.competition.manage',$e->id),403);$c=$this->config($e,(int)$ticket['version'],$internal);abort_unless($c&&hash_equals($c['revision'],$ticket['revision']),409);$cv=$c['version'];$s=$c['setting'];if(!$internal){\App\Services\RegistrationEmailVerification::requireEmail($ticket,$e,'competition',$v['contact_email']);$r->validate(['final_agreement'=>'required|accepted']);}$n=count($v['codes']);$requirements=$c['requirements'];$ackTime=CarbonImmutable::createFromTimestampUTC($ticket['at']);if(!$internal&&($r->hasFile('evidence')||filled($v['internal_reason']??null)||filled($v['acknowledged_at']??null)))throw ValidationException::withMessages(['evidence'=>'Internal evidence is accepted only through the authorized internal form.']);
            if($internal){if(blank($v['internal_reason']??null)||!$r->hasFile('evidence')||blank($v['acknowledged_at']??null))throw ValidationException::withMessages(['evidence'=>'Document prior authorization and signed policy acknowledgment.']);$ackTime=CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$v['acknowledged_at'],'Asia/Manila')->utc();if($ackTime->gt(now()))throw ValidationException::withMessages(['acknowledged_at'=>'Acknowledgment cannot be in the future.']);}
            $submissionKeys=array_unique(array_merge(self::REQUIREMENTS,array_keys($r->all())));
            foreach($submissionKeys as $key){if(!is_string($key)||!($kind=$this->requirementKind($key)))continue;$present=$kind==='drive_video'?filled($r->input($key)):$r->hasFile($key);if($present!==in_array($key,$requirements,true))throw ValidationException::withMessages([$key=>'Provide exactly the requested supporting submissions.']);}
            $supportRules=[];foreach($requirements as $key){$kind=$this->requirementKind($key);$supportRules[$key]=$kind==='drive_video'?'required|string|max:500':($kind==='spreadsheet'?'required|file|max:1024':'required|file|max:5120');}
            $support=$r->validate($supportRules);
            foreach($requirements as $key)if($this->requirementKind($key)==='drive_video'&&(!$this->drive($support[$key])||!($v['sharing_confirmed']??false)||!($v['permissions_confirmed']??false)))throw ValidationException::withMessages([$key=>'Use a Google Drive file link set to Anyone with the link can view. Confirm access and permission to share.']);
            $coach=filled($v['coach_code']??null)?1:0;if(!$this->validSize($cv,$n,$coach))throw ValidationException::withMessages(['codes'=>'The contestant and coach count is outside the published requirements.']);
            if($cv->format==='team'&&blank($v['team_name']??null))throw ValidationException::withMessages(['team_name'=>'Enter the team name.']);
            $prior=DB::table('competition_registrations')->where('public_id',$ticket['key'])->first();if($prior)return $prior->reference_code;
            if($cv->entry_capacity&&DB::table('competition_registrations')->where('competition_id',$cv->competition_id)->whereIn('status',['pending','on_hold','approved'])->count()>=$cv->entry_capacity)throw ValidationException::withMessages(['codes'=>'Competition capacity has been reached.']);
            $extra=\App\Services\RegistrationQuestions::snapshot($c['questions'],$v['additional_answers']??null);$members=[];$school=null;$codes=array_map(fn($code)=>['code'=>$code,'role'=>'contestant'],$v['codes']);if($coach)$codes[]=['code'=>$v['coach_code'],'role'=>'coach'];foreach($codes as $item){try{$d=json_decode(Crypt::decryptString($item['code']),true,512,JSON_THROW_ON_ERROR);}catch(DecryptException|\JsonException $ex){throw ValidationException::withMessages(['codes'=>'Invalid or expired contestant code.']);}
                if(!is_array($d)||($d['purpose']??null)!=='competition-member'||($d['role']??'contestant')!==$item['role']||(bool)($d['internal']??false)!==$internal||(int)($d['edition']??0)!==(int)$e->id||(int)($d['version']??0)!==(int)$cv->id||(int)($d['exp']??0)<now()->timestamp)throw ValidationException::withMessages(['codes'=>'Invalid or expired contestant code.']);
                $p=$this->eligible($e->id)->where('p.id',(int)($d['participant']??0))->first();if(!$p||(int)$p->occupant_version!==(int)($d['occupant']??0)||isset($members[$p->id]))throw ValidationException::withMessages(['codes'=>'A contestant is no longer eligible or is duplicated.']);
                if (isset($d['self_ticket'])) {
                    $own = !$internal && $item['role']==='contestant' && hash_equals((string)$ticket['key'],(string)$d['self_ticket']) ? $this->ownContestant($e,$cv,$v['contact_email']) : null;
                    if (!$own || (int)$own->id !== (int)$p->id || (int)$own->occupant_version !== (int)$p->occupant_version) throw ValidationException::withMessages(['codes'=>'Your verified attendee details changed. Reopen this form or ask the Competition Committee for help.']);
                }
                if($school!==null&&$school!==(int)$p->institution_id)throw ValidationException::withMessages(['codes'=>'All contestants must belong to the same institution.']);$school=(int)$p->institution_id;
                // Each contestant is already linked to an approved attendee; no duplicate school allow-list gate.
                if(DB::table('competition_members as m')->join('competition_registrations as x','x.id','=','m.competition_registration_id')->where('x.competition_id',$cv->competition_id)->whereIn('x.status',['pending','on_hold','approved'])->where('m.participant_id',$p->id)->whereNull('m.removed_at')->exists())throw ValidationException::withMessages(['codes'=>'A contestant already has an active entry in this competition.']);
                if($this->hasPendingAmendmentReservation((int)$cv->competition_id,(int)$p->id))
                    throw ValidationException::withMessages(['codes'=>'An attendee has a pending roster change in this competition. Contact the Competition Committee before registering.']);
                $p->member_role=$item['role'];$members[$p->id]=$p;
            }
            $due=$this->due($cv,$n);$method=null;$bytes=null;$refPayment=null;
            if($due>0){$method=$c['methods']->firstWhere('id',(int)($v['payment_method_id']??0));$refPayment=IndividualRegistration::reference((string)($v['payment_reference']??''));if(!$method||$refPayment===''||(filled($v['payment_amount']??null)&&IndividualRegistration::centavos((string)$v['payment_amount'])!==$due)||!$r->hasFile('receipt'))throw ValidationException::withMessages(['payment_amount'=>'Choose an authorized payment method, enter the receipt reference and upload the separate competition receipt. If an amount is supplied, it must match the published fee.']);[$bytes,$mime,$ext]=$this->receiptBytes($r->file('receipt'),$s);}
            elseif($r->hasFile('receipt')||filled($v['payment_reference']??null)||filled($v['payment_amount']??null)||filled($v['payment_method_id']??null))throw ValidationException::withMessages(['receipt'=>'This competition has no fee. Do not submit payment evidence.']);
            $first=reset($members);$now=now();DB::table('registration_counters')->insertOrIgnore(['kind'=>'competition','last_number'=>0,'created_at'=>$now,'updated_at'=>$now]);$counter=DB::table('registration_counters')->where('kind','competition')->lockForUpdate()->first();$number=(int)$counter->last_number+1;DB::table('registration_counters')->where('kind','competition')->update(['last_number'=>$number,'updated_at'=>$now]);$ref=sprintf('ATT-COM-%06d',$number);
            $metadata=$extra?['custom_answers'=>$extra]:[];if($due>0)$metadata['payment_claim_amount_source']=filled($v['payment_amount']??null)?'registrant_reported':'calculated_fee';
            $id=DB::table('competition_registrations')->insertGetId(['public_id'=>$ticket['key'],'reference_code'=>$ref,'competition_id'=>$cv->competition_id,'competition_version_id'=>$cv->id,'congress_edition_id'=>$e->id,'edition_setting_id'=>$s->id,'institution_id'=>$school,'institution_name_snapshot'=>$first->institution_name_snapshot,'team_name'=>$cv->format==='team'?$v['team_name']:null,'contact_name'=>$v['contact_name'],'contact_email'=>$v['contact_email'],'contact_number'=>$v['contact_number'],'additional_fields'=>$metadata?json_encode($metadata,JSON_THROW_ON_ERROR):null,'currency'=>'PHP','amount_due_centavos'=>$due,'pricing_snapshot'=>json_encode(['fee_centavos'=>(int)$cv->fee_centavos,'fee_basis'=>$cv->fee_basis,'amount_due_centavos'=>$due,'contestants'=>$n,'coaches'=>$coach,'coach_mode'=>$cv->coach_mode,'version'=>$cv->version],JSON_THROW_ON_ERROR),'source'=>$internal?'internal':'public','encoded_by'=>$actor?->id,'internal_reason'=>$internal?$v['internal_reason']:null,'status'=>'pending','submitted_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            if($due>0){$path='competition-receipts/'.Str::uuid().'.'.$ext;if(!Storage::disk('local')->put($path,$bytes))throw ValidationException::withMessages(['receipt'=>'Receipt storage failed.']);$file=DB::table('competition_submissions')->insertGetId(['public_id'=>(string)Str::uuid(),'competition_registration_id'=>$id,'field_key'=>'payment_receipt','kind'=>'receipt','disk'=>'local','storage_path'=>$path,'original_name'=>Str::limit(basename($r->file('receipt')->getClientOriginalName()),200,''),'mime_type'=>$mime,'size_bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'submitted_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);DB::table('competition_payment_claims')->insert(['public_id'=>(string)Str::uuid(),'competition_registration_id'=>$id,'edition_payment_method_id'=>$method->id,'receipt_submission_id'=>$file,'submitted_reference'=>$v['payment_reference'],'normalized_reference'=>$refPayment,'submitted_amount_centavos'=>$due,'status'=>'pending','submitted_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);}
            $evidenceId=null;$evidencePath=null;
            foreach($requirements as $key){$kind=$this->requirementKind($key);if($kind==='drive_video'){DB::table('competition_submissions')->insert(['public_id'=>(string)Str::uuid(),'competition_registration_id'=>$id,'field_key'=>$key,'kind'=>$kind,'external_url'=>$support[$key],'sharing_confirmed_at'=>$now,'permissions_confirmed_at'=>$now,'uploaded_by'=>$actor?->id,'submitted_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);}else{$this->saveSupporting($id,$kind,$support[$key],$s,$paths,$actor?->id,$key);}}
            if($internal)[$evidenceId,$evidencePath]=$this->saveSupporting($id,'evidence',$r->file('evidence'),$s,$paths,$actor->id);
            $position=0;foreach($members as $p)DB::table('competition_members')->insert(['competition_registration_id'=>$id,'congress_edition_id'=>$e->id,'participant_id'=>$p->id,'registration_id'=>$p->registration_id,'occupant_version'=>$p->occupant_version,'full_name_snapshot'=>$p->full_name,'member_role'=>$p->member_role,'position'=>++$position,'added_by'=>$actor?->id,'added_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            $policy=$c['representative'];DB::table('privacy_acknowledgments')->insert(['public_id'=>(string)Str::uuid(),'privacy_policy_id'=>$policy->id,'subject_reference'=>$ticket['key'],'congress_edition_id'=>$e->id,'context'=>'competition_registration','method'=>$internal?'documented':'online','evidence_path'=>$evidencePath,'recorded_by'=>$actor?->id,'policy_content_hash'=>$policy->content_hash,'acknowledged_at'=>$ackTime,'created_at'=>$now]);
            foreach(['registration_terms'=>$cv->registration_terms,'no_refund'=>$cv->no_refund_policy] as $type=>$content)DB::table('competition_policy_acknowledgments')->insert(['competition_registration_id'=>$id,'competition_version_id'=>$cv->id,'policy_type'=>$type,'policy_content_hash'=>hash('sha256',$content),'acknowledged_by_name'=>$v['contact_name'],'signer_capacity'=>'authorized_representative','method'=>$internal?'documented':'online','evidence_submission_id'=>$evidenceId,'recorded_by'=>$actor?->id,'acknowledged_at'=>$ackTime,'created_at'=>$now]);
            $this->audit($actor?->id,$e->id,$internal?'competition.internal_submitted':'competition.submitted','competition_registration',$id,'Representative attested authority and delivery of participant notice version '.$c['privacy']->version.' (hash '.$c['privacy']->content_hash.').');return $ref;
        });}catch(\Throwable $ex){if($path)$paths[]=$path;foreach($paths as $stored)Storage::disk('local')->delete($stored);throw $ex;}$r->session()->forget($key);$r->session()->put($refKey,$reference);return redirect($base);
    }
    public function restart(Request $r){$internal=$this->internal($r,$this->current());$suffix=$internal?'.internal':'';$r->session()->forget([self::AGREEMENT.$suffix,'competition.reference'.$suffix]);return redirect($internal?'/manage/competitions/internal':'/register/competition');}
    public function supporting(Request $r,int $entry,int $submission){$e=$this->current();$this->staff($r,$e,'competition.view');abort_unless($e,404);$f=DB::table('competition_submissions as f')->join('competition_registrations as x','x.id','=','f.competition_registration_id')->where('x.congress_edition_id',$e->id)->where('x.id',$entry)->where('f.id',$submission)->whereIn('f.kind',['document','image','spreadsheet','evidence'])->whereNull('f.superseded_at')->first(['f.*']);abort_unless($this->privateSubmissionValid($f),404);
        if($r->boolean('preview')){
            $mime=$f->mime_type;abort_unless(in_array($mime,['application/pdf','image/png','image/jpeg','image/gif','image/bmp','image/webp','image/avif','image/tiff','image/heic'],true),415);
            $bytes=Storage::disk('local')->get($f->storage_path);abort_unless(is_string($bytes)&&hash_equals($f->sha256,hash('sha256',$bytes)),409);
            try {if($mime==='application/pdf'){$bytes=\App\Services\CertificatePdf::pdfArtwork($bytes,true);$mime='image/jpeg';}elseif(!in_array($mime,['image/png','image/jpeg'],true)){$bytes=\App\Services\RasterUploads::preview($bytes);$mime='image/png';}}catch(\Throwable){abort(422,'Preview unavailable. Download the original file.');}
            return response($bytes,200,['Content-Type'=>$mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Content-Disposition'=>'inline','Content-Security-Policy'=>"default-src 'none'; sandbox"]);
        }
        return Storage::disk('local')->download($f->storage_path,'competition-'. $f->kind.'.'.pathinfo($f->storage_path,PATHINFO_EXTENSION),['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
    public function csv(Request $r)
    {
        $e=$this->current();
        $this->staff($r,$e,'competition.view');
        abort_unless($e,404);
        $edition=$r->query('edition',(string)$e->id);
        abort_unless(is_string($edition) && $edition===(string)$e->id,403);
        $format=$r->query('format','csv');
        abort_unless(is_string($format)&&in_array($format,['csv','xlsx','print'],true),422);
        $listFilters=$this->entryFilters($r);
        $filters=CompetitionReportScope::filters($r);
        $rows=$this->entryQuery($e,$listFilters)->select(['r.id','r.reference_code','r.team_name','r.institution_name_snapshot','r.source','r.status','r.amount_due_centavos','v.title']);
        CompetitionReportScope::apply($rows,$filters,'r');
        // Single statement with indexable correlated aggregates instead of two additional queries per entry.
        $rows->selectSub(DB::table('competition_members as cm')->leftJoin('competition_attendee_identities as ci','ci.competition_member_id','=','cm.id')
            ->whereColumn('cm.competition_registration_id','r.id')->whereNull('cm.removed_at')
            ->selectRaw("string_agg(concat(cm.full_name_snapshot,' (',cm.member_role,')',case when ci.attendee_code is null then '' else concat(' · ',ci.attendee_code) end), '; ' order by cm.position, cm.id)"),'members')
            ->selectSub(DB::table('competition_payment_allocations as a')->join('payment_transactions as t','t.id','=','a.payment_transaction_id')
            ->whereColumn('a.competition_registration_id','r.id')->whereNull('a.reversed_at')->where('t.status','verified')->selectRaw('coalesce(sum(a.amount_centavos),0)'),'verified_centavos');
        $allHeaders=['Congress','Reference','Competition','Team','Institution','Members','Source','Status','Due PHP','Verified PHP'];
        try {$columns=ReportColumns::indices($allHeaders,$r->query('columns'));}
        catch (\InvalidArgumentException) {abort(422,'Choose valid, distinct report columns.');}
        $headers=ReportColumns::project($allHeaders,$columns);
        $values=fn($x)=>ReportColumns::project([$e->title,$x->reference_code,$x->title,$x->team_name,$x->institution_name_snapshot,$x->members??'',$x->source,$x->status,$x->amount_due_centavos/100,$x->verified_centavos/100],$columns);
        $display=static function(array $row)use($headers):array{
            foreach($headers as $i=>$h)if(in_array($h,['Due PHP','Verified PHP'],true))$row[$i]=number_format($row[$i],2,'.','');
            return $row;
        };
        $responseHeaders=['Cache-Control'=>'private, no-store'];
        if($format==='csv'){
            return response()->streamDownload(function()use($rows,$headers,$values,$display){
                $f=fopen('php://output','wb');
                $write=static fn($row)=>fputcsv($f,array_map(static fn($v)=>preg_match('/^[\s\x00-\x1f]*[=+@-]|^[\t\r\n]/u',(string)$v)?"'".$v:(string)$v,$row),',','"','');
                $write($headers);foreach($rows->cursor() as $x)$write($display($values($x)));fclose($f);
            },'mritcong-competition-masterlist.csv',$responseHeaders+['Content-Type'=>'text/csv; charset=UTF-8']);
        }
        $limit=$format==='print'?2000:10000;
        $records=$rows->limit($limit+1)->get();
        abort_if($records->count()>$limit,422,'Too many matching records for this format. Narrow the filters or use CSV.');
        $values=$records->map($values)->all();
        $context=['Congress'=>$e->title,'Report'=>'Competition registration entries','Generated (Manila)'=>now()->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'),'Generated by'=>$r->user()->name,'Exported records'=>count($values)];
        foreach($listFilters+$filters as $key=>$value)$context['Filter: '.$key]=is_array($value)?implode(', ',$value):($value===''?'(all)':$value);
        if($format==='xlsx'){
            $metadata=[['Property','Value']];foreach($context as $key=>$value)$metadata[]=[$key,$value];
            return response(ReportWorkbook::render([$headers,...$values],$metadata),200,$responseHeaders+['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="mritcong-competition-masterlist.xlsx"']);
        }
        $values=array_map($display,$values);$schools=false;
        return response()->view('personnel.report-print',compact('headers','values','context','schools'),200,$responseHeaders);
    }

    public function receipt(Request $r,int $entry) {
        $e=$this->current();$this->staff($r,$e,'competition.view');abort_unless($e,404);
        $file=DB::table('competition_submissions as f')->join('competition_registrations as x','x.id','=','f.competition_registration_id')->where('x.congress_edition_id',$e->id)->where('x.id',$entry)->where('f.kind','receipt')->where('f.field_key','payment_receipt')->whereNull('f.superseded_at')->first(['f.*']);abort_unless($this->receiptValid($file),404);
        if ($r->boolean('preview')) {
            abort_unless(in_array($file->mime_type,['image/png','image/jpeg','image/gif','image/bmp','image/webp','image/avif','image/tiff','image/heic','application/pdf'],true),415);
            $bytes=Storage::disk('local')->get($file->storage_path);
            abort_unless(is_string($bytes) && hash_equals($file->sha256,hash('sha256',$bytes)),409);
            $mime=$file->mime_type;
            if($mime==='application/pdf'){
                try {$bytes=\App\Services\CertificatePdf::pdfArtwork($bytes);$mime='image/jpeg';}
                catch(\InvalidArgumentException $ex){abort(422,'PDF preview unavailable. Download the original receipt.');}
            }
            if(!in_array($mime,['image/png','image/jpeg'],true)){ $bytes=\App\Services\RasterUploads::preview($bytes);$mime='image/png'; }
            return response($bytes,200,['Content-Type'=>$mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Content-Disposition'=>'inline','Content-Security-Policy'=>"default-src 'none'; sandbox"]);
        }
        return Storage::disk('local')->download($file->storage_path,'competition-receipt.'.pathinfo($file->storage_path,PATHINFO_EXTENSION),['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    private function rosterRevision(object $entry, $members): string
    {
        return hash('sha256', json_encode([(int)$entry->id,$entry->status,(string)$entry->updated_at,
            $members->map(fn($m)=>[(int)$m->id,(int)$m->participant_id,(int)$m->occupant_version,$m->member_role,(int)$m->position])->values()->all()], JSON_THROW_ON_ERROR));
    }

    private function correctionEvidence(object $file): bool
    {
        return $file->kind === 'evidence' && preg_match('/\Aroster_correction_[a-f0-9-]{36}\z/D',$file->field_key) === 1;
    }

    public function correctRoster(Request $r,int $entry)
    {
        $e=$this->current();
        abort_unless($e&&$r->user()->can('mritcong.competition.manage',$e->id),403);
        $v=$r->validate(['revision'=>'required|regex:/\A[a-f0-9]{64}\z/D','operation'=>'required|in:add,replace',
            'old_member'=>'required_if:operation,replace|nullable|integer|min:1','role'=>'required_if:operation,add|nullable|in:contestant,coach',
            'attendee_code'=>'required|string|max:40','reason'=>'required|string|min:10|max:1000',
            'confirmed'=>'required|accepted','evidence'=>'required|file|max:5120']);
        $reason=trim($v['reason']);
        if(mb_strlen($reason)<10||preg_match('/[\x00-\x1F\x7F]/u',$reason))throw ValidationException::withMessages(['reason'=>'Explain the authorized roster change in at least 10 characters.']);
        $paths=[];
        try {
            DB::transaction(function()use($r,$entry,$v,$reason,&$paths){
                $u=$this->actor($r);$e=$this->current(true);
                abort_unless($e&&$r->user()->can('mritcong.competition.manage',$e->id),403);
                $x=DB::table('competition_registrations')->where('id',$entry)->where('congress_edition_id',$e->id)->lockForUpdate()->first();
                abort_unless($x,404);
                abort_unless(in_array($x->status,['pending','on_hold'],true),409,'Only entries awaiting review may be corrected.');
                $cv=DB::table('competition_versions')->where('id',$x->competition_version_id)->first();
                $s=DB::table('edition_settings')->where('id',$x->edition_setting_id)->first();
                abort_unless($cv&&$s&&$this->supported($cv)&&$e->congress_date>=CarbonImmutable::now('Asia/Manila')->toDateString()&&(!$cv->starts_at||now()->lt(CarbonImmutable::parse($cv->starts_at))),409,'This competition is no longer available for roster correction.');
                $policy=$this->policy($e->id,'participant');$representative=$this->policy($e->id,'representative');
                abort_unless($policy&&$representative,409,'Current published privacy notices are required for a roster correction.');
                $members=DB::table('competition_members')->where('competition_registration_id',$entry)->whereNull('removed_at')->orderBy('position')->orderBy('id')->lockForUpdate()->get();
                if(!hash_equals($this->rosterRevision($x,$members),$v['revision']))throw ValidationException::withMessages(['revision'=>'The entry changed. Close this form, refresh and review the current roster.']);
                if(DB::table('competition_payment_allocations')->where('competition_registration_id',$entry)->whereNull('reversed_at')->exists()||
                    DB::table('competition_payment_claims')->where('competition_registration_id',$entry)->whereNotIn('status',['pending','on_hold'])->exists())throw ValidationException::withMessages(['operation'=>'This entry has reviewed payment records. Do not change its roster here.']);
                $old=$v['operation']==='replace'?$members->first(fn($m)=>(int)$m->id===(int)$v['old_member']):null;
                if($v['operation']==='replace'&&!$old)throw ValidationException::withMessages(['old_member'=>'Choose a current member of this entry.']);
                $role=$old?$old->member_role:$v['role'];
                $p=$this->eligible($e->id)->where('ai.attendee_code',strtoupper(trim($v['attendee_code'])))->first();
                if(!$p||!$p->attendee_code||(int)$p->institution_id!==(int)$x->institution_id)throw ValidationException::withMessages(['attendee_code'=>'Choose a confirmed current attendee from this entry’s institution.']);
                if(DB::table('competition_members as m')->join('competition_registrations as cr','cr.id','=','m.competition_registration_id')->where('cr.competition_id',$x->competition_id)->whereIn('cr.status',['pending','on_hold','approved'])->where('m.participant_id',$p->id)->whereNull('m.removed_at')->exists())throw ValidationException::withMessages(['attendee_code'=>'This attendee already has an active entry in this competition.']);
                if($this->hasPendingAmendmentReservation((int)$x->competition_id,(int)$p->id))
                    throw ValidationException::withMessages(['attendee_code'=>'This attendee has a pending roster change in this competition. Resolve it before correcting another entry.']);
                $remaining=$members->reject(fn($m)=>$old&&(int)$m->id===(int)$old->id);
                foreach($remaining as $m){
                    $current=$this->eligible($e->id)->where('p.id',$m->participant_id)->first();
                    if(!$current||!$current->attendee_code||(int)$current->occupant_version!==(int)$m->occupant_version||(int)$current->institution_id!==(int)$x->institution_id)throw ValidationException::withMessages(['operation'=>'Another roster member is no longer eligible. Resolve eligibility before saving this correction.']);
                }
                $contestants=$remaining->where('member_role','contestant')->count()+($role==='contestant'?1:0);
                $coaches=$remaining->where('member_role','coach')->count()+($role==='coach'?1:0);
                if(!$this->validSize($cv,$contestants,$coaches))throw ValidationException::withMessages(['operation'=>'The corrected roster must meet the published contestant and coach limits.']);
                if($this->due($cv,$contestants)!==(int)$x->amount_due_centavos)throw ValidationException::withMessages(['operation'=>'This change alters the published fee. Use the normal rejection and new registration process so payment can be reviewed correctly.']);
                // The edition lock serializes this operation with submission, approval and congress roster changes.
                // Keep original submissions and policy acknowledgments; the amendment is separate private evidence.
                [$evidenceId]=$this->saveSupporting($entry,'evidence',$r->file('evidence'),$s,$paths,$u->id,'roster_correction_'.Str::uuid());
                $now=now();
                if($old)DB::table('competition_members')->where('id',$old->id)->update(['removed_at'=>$now,'removed_by'=>$u->id,'removal_reason'=>$reason,'updated_at'=>$now]);
                $position=$old?(int)$old->position:1+(int)DB::table('competition_members')->where('competition_registration_id',$entry)->max('position');
                $newId=DB::table('competition_members')->insertGetId(['competition_registration_id'=>$entry,'congress_edition_id'=>$e->id,'participant_id'=>$p->id,'registration_id'=>$p->registration_id,'occupant_version'=>$p->occupant_version,'full_name_snapshot'=>$p->full_name,'member_role'=>$role,'position'=>$position,'added_by'=>$u->id,'added_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
                DB::table('competition_registrations')->where('id',$entry)->update(['status'=>'on_hold','reviewed_by'=>$u->id,'reviewed_at'=>$now,'review_reason'=>'Roster corrected; fresh review required.','updated_at'=>$now]);
                DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_type'=>'personnel','actor_user_id'=>$u->id,'actor_role'=>'competition_committee','module'=>'competition','action'=>'competition.roster_corrected','subject_type'=>'competition_registration','subject_id'=>(string)$entry,'result'=>'success','reason'=>$reason,'before_values'=>json_encode(['member_id'=>$old?->id,'status'=>$x->status],JSON_THROW_ON_ERROR),'after_values'=>json_encode(['member_id'=>$newId,'role'=>$role,'status'=>'on_hold'],JSON_THROW_ON_ERROR),'evidence_references'=>json_encode(['submission_id'=>$evidenceId],JSON_THROW_ON_ERROR),'metadata'=>json_encode(['participant_policy_id'=>$policy->id,'participant_policy_hash'=>$policy->content_hash,'representative_policy_id'=>$representative->id,'representative_policy_hash'=>$representative->content_hash],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
            });
        } catch(\Throwable $ex) {
            foreach($paths as $path)Storage::disk('local')->delete($path);
            throw $ex;
        }
        \App\Services\WorkspaceNotice::success('Roster correction saved. Review the entry and its supporting evidence before deciding.');
        return redirect('/manage/competitions');
    }

    public function review(Request $r,int $entry) {
        $v=$r->validate(['decision'=>'required|in:approved,on_hold,rejected','confirmed'=>'accepted','reason'=>'required_unless:decision,approved|nullable|string|max:1000','documents_confirmed'=>'nullable|boolean','payment_confirmed'=>'nullable|boolean','verified_reference'=>'nullable|string|max:255','verified_amount'=>['nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],'verified_paid_at'=>'nullable|date_format:Y-m-d\TH:i','roster_revision'=>'nullable|regex:/\A[a-f0-9]{64}\z/D']);
        if ($v['decision']==='rejected' && (blank($v['reason']??null)||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',$v['reason']))) throw ValidationException::withMessages(['reason'=>'Enter a clear reason that can be sent to the registration contact.']);
        if ($v['decision']==='approved' && blank($v['reason']??null)) $v['reason']='Approval confirmed by authorized personnel.';
        DB::transaction(function()use($r,$v,$entry){$u=$this->actor($r);$e=$this->current(true);abort_unless($e&&$r->user()->can('mritcong.competition.manage',$e->id),403);$x=DB::table('competition_registrations')->where('id',$entry)->where('congress_edition_id',$e->id)->lockForUpdate()->first();abort_unless($x,404);abort_unless(in_array($x->status,['pending','on_hold'],true),409);
            $members=DB::table('competition_members')->where('competition_registration_id',$entry)->whereNull('removed_at')->orderBy('position')->orderBy('id')->get();
            $hasCorrections=DB::table('competition_submissions')->where('competition_registration_id',$entry)->where('field_key','like','roster_correction_%')->exists();
            if(($hasCorrections||isset($v['roster_revision']))&&!hash_equals($this->rosterRevision($x,$members),$v['roster_revision']??''))throw ValidationException::withMessages(['decision'=>'The roster changed. Refresh and review the whole entry before deciding.']);
            $ineligible=[];
            foreach($members as $m){
                $p=$this->eligible($e->id)->where('p.id',$m->participant_id)->first();
                if(!$p||(int)$p->occupant_version!==(int)$m->occupant_version||(int)$p->institution_id!==(int)$x->institution_id) $ineligible[]=ucfirst($m->member_role).' (roster position '.$m->position.')';
            }
            $eligibilityNotice=$ineligible?'The following roster members could not be confirmed as eligible congress attendees: '.implode(', ',$ineligible).'. Wait for their congress registration confirmation or contact the Registration Committee before applying again.':'';
            if($v['decision']==='approved'){
                $cv=DB::table('competition_versions')->where('id',$x->competition_version_id)->first();
                abort_unless($cv&&$this->supported($cv),409);
                abort_unless($this->validSize($cv,$members->where('member_role','contestant')->count(),$members->where('member_role','coach')->count()),409);
                if($ineligible)throw ValidationException::withMessages(['decision'=>$eligibilityNotice.' Reject the entry with a clear reason or place it on hold while resolving eligibility.']);
            }
            $submissions=DB::table('competition_submissions')->where('competition_registration_id',$entry)->where('kind','<>','receipt')->whereNull('superseded_at')->lockForUpdate()->get();
            if($v['decision']==='approved'){$required=$this->requirements($cv);if($x->source==='internal')$required[]='evidence';$originals=$submissions->reject(fn($f)=>$this->correctionEvidence($f));if(count($required)!==$originals->count()||array_diff($required,$originals->pluck('field_key')->all())||($submissions->isNotEmpty()&&!($v['documents_confirmed']??false)))throw ValidationException::withMessages(['documents_confirmed'=>'Verify all required documents and actual Drive accessibility before approval.']);foreach($submissions as $f){if((($f->field_key==='evidence'||$this->correctionEvidence($f))?'evidence':$this->requirementKind($f->field_key))!==$f->kind)throw ValidationException::withMessages(['documents_confirmed'=>'Supporting submission does not match its required type.']);if($f->kind==='drive_video'?(!$this->drive($f->external_url)||!$f->sharing_confirmed_at||!$f->permissions_confirmed_at):!$this->privateSubmissionValid($f))throw ValidationException::withMessages(['documents_confirmed'=>'Supporting evidence is missing, invalid or altered.']);}}
            if($v['decision']!=='on_hold')foreach($submissions as $f)DB::table('competition_submissions')->where('id',$f->id)->update(['review_status'=>$v['decision']==='approved'?'verified':'rejected','reviewed_by'=>$u->id,'reviewed_at'=>now(),'review_notes'=>$v['reason'],'updated_at'=>now()]);
            $claim=DB::table('competition_payment_claims')->where('competition_registration_id',$entry)->whereIn('status',['pending','on_hold'])->lockForUpdate()->first();
            if((int)$x->amount_due_centavos>0){abort_unless($claim,409);$file=DB::table('competition_submissions')->where('id',$claim->receipt_submission_id)->where('competition_registration_id',$entry)->first();
                if($v['decision']==='approved'){
                    $method=DB::table('edition_payment_methods')->where('id',$claim->edition_payment_method_id)->where('edition_setting_id',$x->edition_setting_id)->first();
                    if(!$method||!$this->receiptValid($file)||!($v['payment_confirmed']??false)||blank($v['verified_reference']??null)||blank($v['verified_amount']??null)||blank($v['verified_paid_at']??null))throw ValidationException::withMessages(['payment_confirmed'=>'Review intact receipt evidence and confirm the verified payment details.']);
                    $due=$this->due($cv,$members->where('member_role','contestant')->count());$amount=IndividualRegistration::centavos($v['verified_amount']);$ref=IndividualRegistration::reference($v['verified_reference']);$paid=CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$v['verified_paid_at'],'Asia/Manila')->utc();
                    if($due!==(int)$x->amount_due_centavos||$amount!==$due||$ref===''||$paid->gt(now()))throw ValidationException::withMessages(['verified_amount'=>'Verify the exact published competition fee and actual payment date.']);
                    $fingerprint=\App\Services\PaymentMethods::fingerprint($method);
                    if(DB::table('payment_transactions')->where('account_fingerprint',$fingerprint)->where('normalized_reference',$ref)->exists())throw ValidationException::withMessages(['verified_reference'=>'This transaction reference is already recorded.']);
                    if(DB::table('registration_files as f')->join('payment_claims as c','c.receipt_file_id','=','f.id')->where('c.status','verified')->where('f.sha256',$file->sha256)->exists()||DB::table('competition_submissions as f')->join('competition_payment_claims as c','c.receipt_submission_id','=','f.id')->where('c.status','verified')->where('f.sha256',$file->sha256)->exists())throw ValidationException::withMessages(['payment_confirmed'=>'This receipt is already used by a verified payment.']);
                    $now=now();$transaction=DB::table('payment_transactions')->insertGetId(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'edition_payment_method_id'=>$method->id,'provider_name'=>$method->provider_name,'account_fingerprint'=>$fingerprint,'verified_reference'=>$v['verified_reference'],'normalized_reference'=>$ref,'verified_amount_centavos'=>$amount,'paid_at'=>$paid,'verified_by'=>$u->id,'verified_at'=>$now,'verification_notes'=>$v['reason'],'status'=>'verified','created_at'=>$now,'updated_at'=>$now]);
                    DB::table('competition_payment_allocations')->insert(['payment_transaction_id'=>$transaction,'competition_registration_id'=>$entry,'congress_edition_id'=>$e->id,'competition_payment_claim_id'=>$claim->id,'amount_centavos'=>$due,'allocated_by'=>$u->id,'allocated_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
                }
                DB::table('competition_payment_claims')->where('id',$claim->id)->update(['status'=>$v['decision']==='approved'?'verified':$v['decision'],'reviewed_by'=>$u->id,'reviewed_at'=>now(),'review_reason'=>$v['reason'],'updated_at'=>now()]);
                if($v['decision']!=='on_hold'&&$file)DB::table('competition_submissions')->where('id',$file->id)->update(['review_status'=>$v['decision']==='approved'?'verified':'rejected','reviewed_by'=>$u->id,'reviewed_at'=>now(),'review_notes'=>$v['reason'],'updated_at'=>now()]);
            }elseif($v['decision']==='approved')abort_unless($this->due($cv,$members->where('member_role','contestant')->count())===0&&!$claim,409);
            DB::table('competition_registrations')->where('id',$entry)->update(['status'=>$v['decision'],'reviewed_by'=>$u->id,'reviewed_at'=>now(),'review_reason'=>$v['reason'],'approved_at'=>$v['decision']==='approved'?now():null,'updated_at'=>now()]);$this->audit($u->id,$e->id,'competition.'.$v['decision'],'competition_registration',$entry,$v['reason']);
            if($v['decision']!=='on_hold' && DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->value('approval_email_enabled')) {
                if(!app(\App\Services\CongressDelivery::class)->ready())throw ValidationException::withMessages(['decision'=>'Email delivery is not ready. Restore email delivery before reviewing.']);
                app(\App\Services\CongressDelivery::class)->competitionDecision($x,$v['decision'],(int)$u->id,$v['decision']==='rejected'?trim($v['reason']).($eligibilityNotice!==''?"\n\n".$eligibilityNotice:''):null);
            }
        });\App\Services\WorkspaceNotice::success('Competition decision saved. Check the email status for delivery progress.');
        return redirect('/manage/competitions');
    }
}
