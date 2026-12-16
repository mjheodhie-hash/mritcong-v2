<?php
namespace App\Http\Controllers;

use App\Services\BulkRoster;
use App\Services\RegistrationEmailVerification as Verification;
use App\Services\IndividualRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class BulkRegistrationController extends Controller
{
    private const TICKET='mritcong.bulk.agreement';
    private const DONE='mritcong.bulk.completed';
    private function actor(Request $r): ?\App\Models\User {
        if(!$r->routeIs('internal-bulk.*'))return null;
        $edition=DB::table('congress_editions')->where('is_current',true)->where('status','published')->value('id');
        abort_unless($edition && $r->user()?->can('mritcong.registration.manage',$edition),403);
        return $r->user();
    }
    private function key(Request $r,string $key): string {return $r->routeIs('internal-bulk.*')?$key.'.internal.'.$r->user()->id:$key;}
    private function path(Request $r): string {return $r->routeIs('internal-bulk.*')?'/manage/registrations/internal-bulk':'/register/bulk';}
    private function agreed(Request $r,IndividualRegistration $s): array {
        $c=$s->configuration(false,'bulk',$this->actor($r));$t=$r->session()->get($this->key($r,self::TICKET));
        if(!$c||!$s->validTicket($t,$c))throw ValidationException::withMessages(['registration'=>'Read and accept the current agreements first.']);if(!$this->actor($r)&&!Verification::proof($t,$c['edition'],'bulk'))throw ValidationException::withMessages(['email'=>'Verify your email before continuing.']);return [$c,$t];
    }
    public function show(Request $r,IndividualRegistration $s){
        $c=$s->configuration(false,'bulk',$this->actor($r));$t=$r->session()->get($this->key($r,self::TICKET));$agreed=$c&&$s->validTicket($t,$c);
        if($agreed&&!$this->actor($r)&&(int)($t['edition']??0)!==(int)$c['edition']->id){$r->session()->forget($this->key($r,self::TICKET));$agreed=false;}
        $proof=$agreed&&!$this->actor($r)?Verification::proof($t,$c['edition'],'bulk'):null;
        if($agreed&&!$this->actor($r)&&!$proof)return Inertia::location('/register/bulk/email');
        $policy=fn($p)=>['id'=>(int)$p->id,'title'=>$p->title,'version'=>$p->version,'content'=>$p->content];
        return Inertia::render('public/bulk-registration',['verifiedEmail'=>$proof?->email,'internal'=>(bool)$this->actor($r),'walkIn'=>(bool)($c['walkIn']??false),'configuration'=>$c?['title'=>$c['edition']->title,'revision'=>$c['revision'],'fee'=>$c['fee'],'participant'=>$policy($c['privacy']),'representative'=>$policy($c['representative']),'terms'=>$c['s']->registration_terms,'refund'=>$c['s']->no_refund_policy,'questions'=>$agreed?$c['questions']:[],'institutions'=>$agreed?$c['institutions']:[],'methods'=>$agreed?$c['methods']->map(fn($m)=>['id'=>$m->id,'method_type'=>$m->method_type,'provider_name'=>$m->provider_name,'account_name'=>$m->account_name,'account_number'=>$m->account_number,'instructions'=>$m->instructions,'qr'=>IndividualRegistration::hasPaymentQr($m)?$this->path($r).'/payment-qr/'.$m->id:null]):[],'evidenceLimit'=>min((int)$c['s']->supporting_document_max_bytes,5*1024*1024),'min'=>(int)$c['s']->minimum_bulk_size,'max'=>min(500,(int)$c['s']->roster_max_rows,(int)($c['s']->maximum_bulk_size??500))]:null,'agreed'=>(bool)$agreed,'ticketKey'=>$agreed?$t['key']:null,'completed'=>$r->session()->get($this->key($r,self::DONE))['reference']??null,'csrf'=>csrf_token()])->toResponse($r)->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
    public function acknowledge(Request $r,IndividualRegistration $s){
        $v=$r->validate(['revision'=>'required|string|size:64','privacy'=>'required|accepted','participant_notice'=>'required|accepted','terms'=>'required|accepted','refund'=>'required|accepted','authority'=>'required|accepted']);
        $c=$s->configuration(false,'bulk',$this->actor($r));if(!$c||!hash_equals($c['revision'],$v['revision']))throw ValidationException::withMessages(['revision'=>'Agreements changed. Review again.']);
        $r->session()->forget($this->key($r,self::DONE));$r->session()->put($this->key($r,self::TICKET),$s->ticket($c)+['edition'=>$c['edition']->id]);return redirect($this->path($r),303);
    }
    public function preview(Request $r,IndividualRegistration $s){
        [$c,$t]=$this->agreed($r,$s);$v=$r->validate(['ticket_key'=>'required|uuid','roster'=>'required|file|max:1024','mapping'=>'nullable|string|max:4096','inspect_only'=>'nullable|boolean','worksheet'=>'nullable|integer|min:0|max:19']);abort_unless(hash_equals($t['key'],$v['ticket_key']),403);
        $file=$r->file('roster');$worksheet=isset($v['worksheet'])?(int)$v['worksheet']:null;
        unset($t['roster_hash'],$t['roster_mapping'],$t['roster_preview_key'],$t['roster_format'],$t['roster_worksheet']);$r->session()->put($this->key($r,self::TICKET),$t);
        if($r->boolean('inspect_only'))return response()->json(BulkRoster::inspect($file,$c,$worksheet))->header('Cache-Control','private, no-store');
        $mapping=null;
        if($r->filled('mapping')){try{$mapping=json_decode((string)$r->input('mapping'),true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw ValidationException::withMessages(['roster'=>'Invalid column mapping.']);}if(!is_array($mapping))throw ValidationException::withMessages(['roster'=>'Invalid column mapping.']);}
        $members=BulkRoster::parse($file,$c,$mapping,$worksheet);
        // Validate the full roster before issuing a preview token. Avoid revealing
        // somebody else's registration status or contact details to the uploader.
        BulkRoster::assertAvailableEmails($members,(int)$c['edition']->id);
        $t['roster_format']=strtolower($file->getClientOriginalExtension());$t['roster_worksheet']=$worksheet;$hash=hash_file('sha256',$file->getRealPath());$t['roster_hash']=$hash;$t['roster_mapping']=$mapping;$t['roster_preview_key']=(string)\Illuminate\Support\Str::uuid();$r->session()->put($this->key($r,self::TICKET),$t);
        return response()->json(['members'=>$members,'duplicate_names'=>BulkRoster::duplicateNames($members),'hash'=>$hash,'preview_key'=>$t['roster_preview_key'],'quote'=>BulkRoster::quote($c,count($members))])->header('Cache-Control','private, no-store');
    }
    public function store(Request $r,IndividualRegistration $s){
        $actor=$this->actor($r);
        $done=$r->session()->get($this->key($r,self::DONE));if($done&&\App\Services\WorkflowInput::sameToken($done['key'],$r->input('ticket_key')))return redirect($this->path($r),303);
        [$c,$t]=$this->agreed($r,$s);$v=$r->validate(['additional_answers'=>'nullable|array|max:15','ticket_key'=>'required|uuid','full_name'=>'required|string|max:255','email'=>'required|email:rfc|max:255','contact_number'=>['required','string','max:40','regex:/^[+0-9().\s-]{7,40}$/D'],'institution_id'=>'required|integer|min:0','other_institution'=>'required_if:institution_id,0|nullable|string|max:255','institution_address'=>'required|string|max:500','payment_method_id'=>($c['fee']>0?'required':'prohibited').'|nullable|integer','payment_reference'=>($c['fee']>0?'required':'prohibited').'|nullable|string|max:255','payment_amount'=>[$c['fee']>0?'sometimes':'prohibited','nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],'receipt'=>($c['fee']>0?'required':'prohibited').'|nullable|file|max:5120','roster'=>'required|file|max:1024','roster_hash'=>'required|string|size:64','roster_preview_key'=>'required|uuid','faculty_count'=>'nullable|integer|min:0|max:500','authority'=>'required|accepted']);
        abort_unless(hash_equals($t['key'],$v['ticket_key']),403);
        if(!$actor){Verification::requireEmail($t,$c['edition'],'bulk',$v['email']);$r->validate(['final_agreement'=>'required|accepted']);}
        if(!isset($t['roster_hash'],$t['roster_preview_key'])||!hash_equals($t['roster_hash'],$v['roster_hash'])||!hash_equals($t['roster_preview_key'],$v['roster_preview_key']))throw ValidationException::withMessages(['roster'=>'Preview the current roster before submitting.']);
        if(!\App\Services\WorkflowInput::contactNumber($v['contact_number']))throw ValidationException::withMessages(['contact_number'=>'Enter a valid contact number.']);
        if($actor)$v+=$r->validate(['internal_category'=>['required',\Illuminate\Validation\Rule::in($s->internalCategories($c))],'internal_reason'=>'required|string|min:10|max:1000','evidence_confirmed'=>'required|accepted','acknowledged_at'=>'required|date_format:Y-m-d\TH:i','evidence'=>'required|file|mimes:pdf|max:5120']);
        $record=$s->submit($v,$t,$r->file('receipt'),$r->file('roster'),$actor,$actor?$r->file('evidence'):null);$r->session()->forget($this->key($r,self::TICKET));$r->session()->put($this->key($r,self::DONE),['key'=>$t['key'],'reference'=>$record->reference_code]);return redirect($this->path($r),303);
    }
    public function restart(Request $r){$this->actor($r);$r->session()->forget([$this->key($r,self::TICKET),$this->key($r,self::DONE)]);return redirect($this->path($r),303);}
    public function template(string $type){
        abort_unless(in_array($type,['csv','xlsx','names','detailed','names-xlsx','detailed-xlsx'],true),404);
        $columns=[...BulkRoster::TEMPLATE_COLUMNS,...BulkRoster::DETAIL_COLUMNS];
        $xlsx=$type==='xlsx'||str_ends_with($type,'-xlsx');$ext=$xlsx?'xlsx':'csv';
        $bytes=$xlsx?\App\Services\ReportWorkbook::render([$columns],[],true):implode(',',$columns)."\r\n";
        return response($bytes,200,['Content-Type'=>$xlsx?'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet':'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="bulk-registration-template.'.$ext.'"']);
    }
    public function qr(Request $r,IndividualRegistration $s,int $method){[$c]=$this->agreed($r,$s);$selected=$c['methods']->firstWhere('id',$method);abort_unless(IndividualRegistration::hasPaymentQr($selected),404);$path=$selected->payment_qr_path;abort_unless(is_string($path)&&preg_match('/\Apayment-qr\/[a-f0-9-]{36}\.png\z/D',$path)&&Storage::disk('local')->exists($path),404);return Storage::disk('local')->response($path,'payment-qr.png',['Content-Type'=>'image/png','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'],'inline');}
}
