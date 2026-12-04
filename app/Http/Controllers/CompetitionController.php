<?php

namespace App\Http\Controllers;

use App\Services\IndividualAttendance;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class CompetitionController extends Controller
{
    private const AGREEMENT='mritcong.competition.agreement';
    private function current(bool $lock=false): ?object { return app(IndividualAttendance::class)->current($lock); }
    private function staff(Request $r,?object $e,string $ability): void { abort_unless($e?$r->user()->can('mritcong.'.$ability,$e->id):$r->user()->can('mritcong.admin'),403); }
    private function actor(Request $r): object { $u=DB::table('users')->where('id',$r->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();abort_unless($u,403);return $u; }
    private function versions(int $edition) { return DB::table('competition_versions as v')->join('competitions as c','c.id','=','v.competition_id')->where('v.congress_edition_id',$edition)->where('c.congress_edition_id',$edition)->where('c.is_active',true)->where('v.status','published')->select('v.*'); }
    private function supported(object $v): bool { return $v->fee_centavos!==null&&(int)$v->fee_centavos===0&&in_array($v->coach_mode,['none','separate','counted'],true)&&($v->coach_mode!=='none'||!$v->coach_required)&&($v->coach_mode!=='counted'||($v->format==='team'&&(int)$v->max_members>=2))&&empty($v->eligibility_rules)&&empty($v->form_fields)&&empty($v->submission_requirements)&&!blank($v->mechanics)&&!blank($v->registration_terms)&&!blank($v->no_refund_policy)&&(int)$v->min_members>=1&&(int)$v->max_members<=50; }
    private function validSize(object $v,int $contestants,int $coaches): bool {
        if($contestants<1||$coaches>1||($v->coach_mode==='none'&&$coaches!==0)||($v->coach_required&&$coaches!==1))return false;
        $size=$contestants+($v->coach_mode==='counted'?$coaches:0);
        return $size>=(int)$v->min_members&&$size<=(int)$v->max_members&&($v->format!=='individual'||$contestants===1);
    }
    private function during($opens,$closes): bool { return $opens&&$closes&&now()->gte(CarbonImmutable::parse($opens))&&now()->lt(CarbonImmutable::parse($closes)); }
    private function policy(int $edition,string $audience): ?object {
        $q=DB::table('privacy_policies')->where('audience',$audience)->where('status','published');
        $p=(clone $q)->where('congress_edition_id',$edition)->first()??$q->whereNull('congress_edition_id')->first();
        return $p&&!blank($p->content)&&hash_equals($p->content_hash,hash('sha256',$p->content))?$p:null;
    }
    private function config(?object $e,?int $version=null): ?array {
        if(!$e||!$e->end_date||$e->end_date<CarbonImmutable::now('Asia/Manila')->toDateString())return null;
        $s=DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->first();
        if(!$s||!$s->public_competition_enabled||!$this->during($s->competition_opens_at,$s->competition_closes_at))return null;
        $p=$this->policy($e->id,'participant');$rep=$this->policy($e->id,'representative');
        if(!$p||!$rep)return null;
        $versions=$this->versions($e->id)->orderBy('v.title')->get()->filter(fn($v)=>$this->supported($v)&&$this->during($v->registration_opens_at,$v->registration_closes_at))->values();
        if(!$version)return ['edition'=>$e,'setting'=>$s,'privacy'=>$p,'representative'=>$rep,'versions'=>$versions];
        $v=$versions->firstWhere('id',$version);if(!$v)return null;
        return ['edition'=>$e,'setting'=>$s,'privacy'=>$p,'representative'=>$rep,'version'=>$v,'revision'=>$this->revision($s,$v,$p,$rep)];
    }
    private function revision(object $s,object $v,object $p,object $rep): string { return hash('sha256',json_encode([$s->id,$v->id,$p->id,$p->content_hash,$rep->id,$rep->content_hash,hash('sha256',$v->registration_terms),hash('sha256',$v->no_refund_policy),hash('sha256',$v->mechanics)],JSON_THROW_ON_ERROR)); }
    private function eligible(int $edition) { return DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')->where('r.congress_edition_id',$edition)->where('r.status','approved')->where('p.status','active')->select(['p.id','p.full_name','p.occupant_version','p.registration_id','p.participant_code','r.reference_code','r.institution_id','r.institution_name_snapshot']); }
    private function audit(?int $actor,int $edition,string $action,string $subject,int $id,?string $reason=null):void { DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$edition,'actor_type'=>$actor?'personnel':'public','actor_user_id'=>$actor,'module'=>'competition','action'=>$action,'subject_type'=>$subject,'subject_id'=>(string)$id,'result'=>'success','reason'=>$reason,'occurred_at'=>now()]); }
    public function index(Request $r) {
        $e=$this->current();$this->staff($r,$e,'competition.view');$admin=$r->user()->can('mritcong.admin');$manage=$e&&$r->user()->can('mritcong.competition.manage',$e->id);$search=$r->query('search','');abort_unless(is_string($search)&&mb_strlen($search)<=100,422);$search=trim($search);
        $versions=$e?$this->versions($e->id)->orderBy('v.title')->get(['v.id','v.competition_id','v.title','v.version','v.format','v.min_members','v.max_members','v.fee_centavos','v.entry_capacity','v.registration_opens_at','v.registration_closes_at','v.mechanics','v.registration_terms','v.no_refund_policy','v.coach_mode','v.coach_required','v.eligibility_rules','v.form_fields','v.submission_requirements']):collect();
        $entries=$e?DB::table('competition_registrations as r')->join('competition_versions as v','v.id','=','r.competition_version_id')->where('r.congress_edition_id',$e->id)->orderByDesc('r.id')->paginate(25,['r.id','r.reference_code','r.team_name','r.institution_name_snapshot','r.status','r.amount_due_centavos','v.title'])->withQueryString():null;
        if($entries)$entries->getCollection()->transform(function($entry){$entry->members=DB::table('competition_members')->where('competition_registration_id',$entry->id)->whereNull('removed_at')->orderBy('position')->get(['full_name_snapshot','member_role'])->map(fn($m)=>$m->full_name_snapshot.' ('.$m->member_role.')')->values();return $entry;});
        $people=$manage&&$search!==''?$this->eligible($e->id)->where(fn($q)=>$q->whereRaw('lower(p.full_name) LIKE ?',['%'.mb_strtolower($search).'%'])->orWhere('r.reference_code',$search))->orderBy('p.full_name')->limit(30)->get(['p.id','p.full_name','p.participant_code','r.reference_code','r.institution_name_snapshot']):[];
        return Inertia::render('admin/competitions',['edition'=>$e?->title,'admin'=>$admin,'manage'=>(bool)$manage,'versions'=>$versions->map(fn($v)=>['id'=>$v->id,'competition_id'=>$v->competition_id,'title'=>$v->title,'version'=>$v->version,'format'=>$v->format,'min_members'=>$v->min_members,'max_members'=>$v->max_members,'supported'=>$this->supported($v),'coach_mode'=>$v->coach_mode,'coach_required'=>(bool)$v->coach_required,'entry_capacity'=>$v->entry_capacity,'opens'=>$v->registration_opens_at?CarbonImmutable::parse($v->registration_opens_at)->setTimezone('Asia/Manila')->format('Y-m-d\TH:i'):'','closes'=>$v->registration_closes_at?CarbonImmutable::parse($v->registration_closes_at)->setTimezone('Asia/Manila')->format('Y-m-d\TH:i'):'','mechanics'=>$v->mechanics,'terms'=>$v->registration_terms,'refund'=>$v->no_refund_policy]),'entries'=>$entries,'people'=>$people,'search'=>$search,'csrf'=>csrf_token()]);
    }
    public function publish(Request $r) {
        $v=$r->validate(['title'=>'required|string|max:200','competition_id'=>'nullable|integer|min:1','expected_version'=>'required|integer|min:0','format'=>'required|in:individual,team','min_members'=>'required|integer|min:1|max:50','max_members'=>'required|integer|min:1|max:50|gte:min_members','entry_capacity'=>'nullable|integer|min:1|max:10000','opens'=>'required|date_format:Y-m-d\TH:i','closes'=>'required|date_format:Y-m-d\TH:i','mechanics'=>'required|string|max:20000','terms'=>'required|string|max:20000','refund'=>'required|string|max:20000','coach_mode'=>'sometimes|in:none,separate,counted','coach_required'=>'sometimes|boolean','free_confirmed'=>'accepted','confirmed'=>'accepted','password'=>'required|string|max:128','reason'=>'required|string|max:1000']);
        $v['coach_mode']=$v['coach_mode']??'none';$v['coach_required']=(bool)($v['coach_required']??false);
        if(($v['coach_mode']==='none'&&$v['coach_required'])||($v['coach_mode']==='counted'&&($v['format']!=='team'||(int)$v['max_members']<2)))throw ValidationException::withMessages(['coach_mode'=>'Choose compatible coach and member limits.']);
        if($v['format']==='individual'&&((int)$v['min_members']!==1||(int)$v['max_members']!==1))throw ValidationException::withMessages(['min_members'=>'Individual competitions require exactly one contestant.']);
        $opens=CarbonImmutable::createFromFormat('Y-m-d\TH:i',$v['opens'],'Asia/Manila')->startOfMinute();$closes=CarbonImmutable::createFromFormat('Y-m-d\TH:i',$v['closes'],'Asia/Manila')->startOfMinute();
        if($opens->gte($closes))throw ValidationException::withMessages(['closes'=>'Closing time must follow opening time.']);
        DB::transaction(function()use($r,$v,$opens,$closes){$u=$this->actor($r);abort_unless($u->account_type==='super_admin'&&$r->user()->can('mritcong.admin'),403);if(!Hash::check($v['password'],$u->password))throw ValidationException::withMessages(['password'=>'Incorrect password.']);$e=$this->current(true);abort_unless($e,409);
            if($closes->toDateString()>$e->end_date)throw ValidationException::withMessages(['closes'=>'Registration must close by the congress end date.']);
            $now=now();$cid=$v['competition_id']??null;
            if($cid){$c=DB::table('competitions')->where('id',$cid)->where('congress_edition_id',$e->id)->lockForUpdate()->first();abort_unless($c,404);$prior=DB::table('competition_versions')->where('competition_id',$cid)->where('status','published')->first();abort_unless($prior&&(int)$prior->version===(int)$v['expected_version'],409);DB::table('competition_versions')->where('id',$prior->id)->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);$number=(int)$prior->version+1;}
            else{abort_unless((int)$v['expected_version']===0,409);$cid=DB::table('competitions')->insertGetId(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'slug'=>Str::slug($v['title']).'-'.Str::lower(Str::random(12)),'is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);$number=1;}
            $id=DB::table('competition_versions')->insertGetId(['competition_id'=>$cid,'congress_edition_id'=>$e->id,'version'=>$number,'title'=>$v['title'],'mechanics'=>$v['mechanics'],'format'=>$v['format'],'min_members'=>$v['min_members'],'max_members'=>$v['max_members'],'coach_mode'=>$v['coach_mode'],'coach_required'=>$v['coach_required'],'fee_centavos'=>0,'fee_basis'=>'per_entry','entry_capacity'=>$v['entry_capacity']??null,'registration_opens_at'=>$opens->utc(),'registration_closes_at'=>$closes->utc(),'registration_terms'=>$v['terms'],'no_refund_policy'=>$v['refund'],'status'=>'published','created_by'=>$u->id,'published_by'=>$u->id,'published_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);$this->audit($u->id,$e->id,'competition.published','competition_version',$id,$v['reason']);
        });return redirect('/manage/competitions');
    }
    public function issue(Request $r,int $participant) {
        $v=$r->validate(['version_id'=>'required|integer|min:1','member_role'=>'sometimes|in:contestant,coach','confirmed'=>'accepted','reason'=>'required|string|max:1000']);
        $code=DB::transaction(function()use($r,$participant,$v){$u=$this->actor($r);$e=$this->current(true);abort_unless($e&&$r->user()->can('mritcong.competition.eligibility',$e->id),403);$c=$this->config($e,(int)$v['version_id']);abort_unless($c,409);$role=$v['member_role']??'contestant';if($role==='coach'&&$c['version']->coach_mode==='none')throw ValidationException::withMessages(['member_role'=>'This competition does not accept coaches.']);$p=$this->eligible($e->id)->where('p.id',$participant)->first();abort_unless($p,404);$this->audit($u->id,$e->id,'competition.access_issued','participant',$participant,$v['reason']);return Crypt::encryptString(json_encode(['purpose'=>'competition-member','edition'=>$e->id,'version'=>$c['version']->id,'participant'=>$p->id,'role'=>$role,'occupant'=>$p->occupant_version,'exp'=>now()->addMinutes(30)->timestamp],JSON_THROW_ON_ERROR));});
        return response()->json(['code'=>$code])->header('Cache-Control','private, no-store');
    }
    public function show(Request $r) {
        $c=$this->config($this->current());$ticket=$r->session()->get(self::AGREEMENT);$selected=$ticket?$this->config($this->current(),(int)$ticket['version']):null;
        if(!$selected||!hash_equals($selected['revision'],$ticket['revision']??'')||now()->timestamp>(int)($ticket['expires']??0)){$selected=null;$ticket=null;$r->session()->forget(self::AGREEMENT);}
        return response()->view('public.competition-registration',['config'=>$c,'selected'=>$selected,'ticket'=>$ticket,'reference'=>$r->session()->get('competition.reference'),'revisions'=>$c?$c['versions']->mapWithKeys(fn($v)=>[$v->id=>$this->revision($c['setting'],$v,$c['privacy'],$c['representative'])]):[]])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
    public function acknowledge(Request $r) {
        $v=$r->validate(['version_id'=>'required|integer|min:1','revision'=>'required|string|size:64','privacy'=>'accepted','representative'=>'accepted','terms'=>'accepted','refund'=>'accepted','authority'=>'accepted']);$c=$this->config($this->current(),(int)$v['version_id']);abort_unless($c&&hash_equals($c['revision'],$v['revision']),409);
        $r->session()->put(self::AGREEMENT,['key'=>(string)Str::uuid(),'version'=>$c['version']->id,'revision'=>$c['revision'],'at'=>now()->timestamp,'expires'=>now()->addMinutes(30)->timestamp]);$r->session()->forget('competition.reference');return redirect('/register/competition');
    }
    public function store(Request $r) {
        $v=$r->validate(['ticket_key'=>'required|uuid','team_name'=>'nullable|string|max:200','contact_name'=>'required|string|max:200','contact_email'=>'required|email:rfc|max:254','contact_number'=>'required|string|max:40','codes'=>'required|array|min:1|max:50','codes.*'=>'required|string|max:2048|distinct','coach_code'=>'nullable|string|max:2048']);
        $ticket=$r->session()->get(self::AGREEMENT);abort_unless($ticket&&hash_equals($ticket['key'],$v['ticket_key'])&&now()->timestamp<=(int)$ticket['expires'],409);
        $reference=DB::transaction(function()use($v,$ticket){$e=$this->current(true);$c=$this->config($e,(int)$ticket['version']);abort_unless($c&&hash_equals($c['revision'],$ticket['revision']),409);$cv=$c['version'];$s=$c['setting'];$n=count($v['codes']);
            $coach=filled($v['coach_code']??null)?1:0;if(!$this->validSize($cv,$n,$coach))throw ValidationException::withMessages(['codes'=>'The contestant and coach count is outside the published requirements.']);
            if($cv->format==='team'&&blank($v['team_name']??null))throw ValidationException::withMessages(['team_name'=>'Enter the team name.']);
            $prior=DB::table('competition_registrations')->where('public_id',$ticket['key'])->first();if($prior)return $prior->reference_code;
            if($cv->entry_capacity&&DB::table('competition_registrations')->where('competition_id',$cv->competition_id)->whereIn('status',['pending','on_hold','approved'])->count()>=$cv->entry_capacity)throw ValidationException::withMessages(['codes'=>'Competition capacity has been reached.']);
            $members=[];$school=null;$codes=array_map(fn($code)=>['code'=>$code,'role'=>'contestant'],$v['codes']);if($coach)$codes[]=['code'=>$v['coach_code'],'role'=>'coach'];foreach($codes as $item){try{$d=json_decode(Crypt::decryptString($item['code']),true,512,JSON_THROW_ON_ERROR);}catch(DecryptException|\JsonException $ex){throw ValidationException::withMessages(['codes'=>'Invalid or expired contestant code.']);}
                if(!is_array($d)||($d['purpose']??null)!=='competition-member'||($d['role']??'contestant')!==$item['role']||(int)($d['edition']??0)!==(int)$e->id||(int)($d['version']??0)!==(int)$cv->id||(int)($d['exp']??0)<now()->timestamp)throw ValidationException::withMessages(['codes'=>'Invalid or expired contestant code.']);
                $p=$this->eligible($e->id)->where('p.id',(int)($d['participant']??0))->first();if(!$p||(int)$p->occupant_version!==(int)($d['occupant']??0)||isset($members[$p->id]))throw ValidationException::withMessages(['codes'=>'A contestant is no longer eligible or is duplicated.']);
                if($school!==null&&$school!==(int)$p->institution_id)throw ValidationException::withMessages(['codes'=>'All contestants must belong to the same institution.']);$school=(int)$p->institution_id;
                if(!DB::table('edition_institutions')->where('edition_setting_id',$s->id)->where('institution_id',$school)->where('is_eligible',true)->exists())throw ValidationException::withMessages(['codes'=>'The institution is not eligible under current settings.']);
                if(DB::table('competition_members as m')->join('competition_registrations as x','x.id','=','m.competition_registration_id')->where('x.competition_id',$cv->competition_id)->whereIn('x.status',['pending','on_hold','approved'])->where('m.participant_id',$p->id)->whereNull('m.removed_at')->exists())throw ValidationException::withMessages(['codes'=>'A contestant already has an active entry in this competition.']);$p->member_role=$item['role'];$members[$p->id]=$p;
            }
            $first=reset($members);$now=now();DB::table('registration_counters')->insertOrIgnore(['kind'=>'competition','last_number'=>0,'created_at'=>$now,'updated_at'=>$now]);$counter=DB::table('registration_counters')->where('kind','competition')->lockForUpdate()->first();$number=(int)$counter->last_number+1;DB::table('registration_counters')->where('kind','competition')->update(['last_number'=>$number,'updated_at'=>$now]);$ref=sprintf('ATT-COM-%06d',$number);
            $id=DB::table('competition_registrations')->insertGetId(['public_id'=>$ticket['key'],'reference_code'=>$ref,'competition_id'=>$cv->competition_id,'competition_version_id'=>$cv->id,'congress_edition_id'=>$e->id,'edition_setting_id'=>$s->id,'institution_id'=>$school,'institution_name_snapshot'=>$first->institution_name_snapshot,'team_name'=>$cv->format==='team'?$v['team_name']:null,'contact_name'=>$v['contact_name'],'contact_email'=>$v['contact_email'],'contact_number'=>$v['contact_number'],'currency'=>'PHP','amount_due_centavos'=>0,'pricing_snapshot'=>json_encode(['fee_centavos'=>0,'contestants'=>$n,'coaches'=>$coach,'coach_mode'=>$cv->coach_mode,'version'=>$cv->version],JSON_THROW_ON_ERROR),'source'=>'public','status'=>'pending','submitted_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            $position=0;foreach($members as $p)DB::table('competition_members')->insert(['competition_registration_id'=>$id,'congress_edition_id'=>$e->id,'participant_id'=>$p->id,'registration_id'=>$p->registration_id,'occupant_version'=>$p->occupant_version,'full_name_snapshot'=>$p->full_name,'member_role'=>$p->member_role,'position'=>++$position,'added_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            $policy=$c['representative'];DB::table('privacy_acknowledgments')->insert(['public_id'=>(string)Str::uuid(),'privacy_policy_id'=>$policy->id,'subject_reference'=>$ticket['key'],'congress_edition_id'=>$e->id,'context'=>'competition_registration','method'=>'online','policy_content_hash'=>$policy->content_hash,'acknowledged_at'=>CarbonImmutable::createFromTimestampUTC($ticket['at']),'created_at'=>$now]);
            foreach(['registration_terms'=>$cv->registration_terms,'no_refund'=>$cv->no_refund_policy] as $type=>$content)DB::table('competition_policy_acknowledgments')->insert(['competition_registration_id'=>$id,'competition_version_id'=>$cv->id,'policy_type'=>$type,'policy_content_hash'=>hash('sha256',$content),'acknowledged_by_name'=>$v['contact_name'],'signer_capacity'=>'authorized_representative','method'=>'online','acknowledged_at'=>CarbonImmutable::createFromTimestampUTC($ticket['at']),'created_at'=>$now]);
            $this->audit(null,$e->id,'competition.submitted','competition_registration',$id,'Representative attested authority and delivery of participant notice version '.$c['privacy']->version.' (hash '.$c['privacy']->content_hash.').');return $ref;
        });$r->session()->forget(self::AGREEMENT);$r->session()->put('competition.reference',$reference);return redirect('/register/competition');
    }
    public function restart(Request $r){$r->session()->forget([self::AGREEMENT,'competition.reference']);return redirect('/register/competition');}
    public function review(Request $r,int $entry) {
        $v=$r->validate(['decision'=>'required|in:approved,on_hold,rejected','confirmed'=>'accepted','reason'=>'required|string|max:1000']);
        DB::transaction(function()use($r,$v,$entry){$u=$this->actor($r);$e=$this->current(true);abort_unless($e&&$r->user()->can('mritcong.competition.manage',$e->id),403);$x=DB::table('competition_registrations')->where('id',$entry)->where('congress_edition_id',$e->id)->lockForUpdate()->first();abort_unless($x,404);abort_unless(in_array($x->status,['pending','on_hold'],true),409);
            if($v['decision']==='approved'){$cv=DB::table('competition_versions')->where('id',$x->competition_version_id)->first();abort_unless($cv&&$this->supported($cv)&&(int)$x->amount_due_centavos===0,409);$members=DB::table('competition_members')->where('competition_registration_id',$entry)->whereNull('removed_at')->get();abort_unless($this->validSize($cv,$members->where('member_role','contestant')->count(),$members->where('member_role','coach')->count()),409);foreach($members as $m){$p=$this->eligible($e->id)->where('p.id',$m->participant_id)->first();abort_unless($p&&(int)$p->occupant_version===(int)$m->occupant_version&&(int)$p->institution_id===(int)$x->institution_id,409);}}
            DB::table('competition_registrations')->where('id',$entry)->update(['status'=>$v['decision'],'reviewed_by'=>$u->id,'reviewed_at'=>now(),'review_reason'=>$v['reason'],'approved_at'=>$v['decision']==='approved'?now():null,'updated_at'=>now()]);$this->audit($u->id,$e->id,'competition.'.$v['decision'],'competition_registration',$entry,$v['reason']);
        });return redirect('/manage/competitions');
    }
}
