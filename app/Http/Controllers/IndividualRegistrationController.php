<?php

namespace App\Http\Controllers;

use App\Services\IndividualRegistration;
use App\Services\RegistrationEmailVerification as Verification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class IndividualRegistrationController extends Controller
{
    private function actor(Request $request): ?\App\Models\User
    {
        if (!$request->routeIs('internal-individual.*')) return null;
        $edition=DB::table('congress_editions')->where('is_current',true)->where('status','published')->value('id');
        abort_unless($edition && $request->user()?->can('mritcong.registration.manage',$edition),403);
        return $request->user();
    }

    private function key(Request $request,string $key): string
    {
        return $request->routeIs('internal-individual.*') ? $key.'.internal.'.$request->user()->id : $key;
    }

    private function routeName(Request $request,string $action): string
    {
        return ($request->routeIs('internal-individual.*')?'internal-individual.':'individual.').$action;
    }

    public function show(Request $request, IndividualRegistration $service)
    {
        $actor=$this->actor($request);
        $c=$service->configuration(false,'individual',$actor);
        $ticket=$request->session()->get($this->key($request,IndividualRegistration::TICKET));
        $agreed=$c && $service->validTicket($ticket,$c);
        if($agreed&&!$actor&&(int)($ticket['edition']??0)!==(int)$c['edition']->id){$request->session()->forget($this->key($request,IndividualRegistration::TICKET));$agreed=false;}
        $proof=$agreed&&!$actor?Verification::proof($ticket,$c['edition'],'individual'):null;
        if($agreed&&!$actor&&!$proof)return Inertia::location('/register/individual/email');
        return Inertia::render('public/individual-registration',[
            'verifiedEmail'=>$proof?->email,'internal'=>(bool)$actor,'walkIn'=>(bool)($c['walkIn']??false),
            'configuration'=>$c ? ['title'=>$c['edition']->title,'revision'=>$c['revision'],'fee'=>$c['fee'],
                'policy'=>['title'=>$c['privacy']->title,'version'=>$c['privacy']->version,'content'=>$c['privacy']->content],
                'terms'=>$c['s']->registration_terms,'refund'=>$c['s']->no_refund_policy,
                'questions'=>$agreed?$c['questions']:[],'institutions'=>$agreed?$c['institutions']:[],
                'methods'=>$agreed?$c['methods']->map(fn($m)=>[
                    'id'=>$m->id,'method_type'=>$m->method_type,'provider_name'=>$m->provider_name,'account_name'=>$m->account_name,'account_number'=>$m->account_number,
                    'instructions'=>$m->instructions,'qr'=>IndividualRegistration::hasPaymentQr($m)?route($this->routeName($request,'qr'),$m->id):null]):[],
                'receiptLimit'=>min((int)$c['s']->receipt_max_bytes,5*1024*1024),'evidenceLimit'=>min((int)$c['s']->supporting_document_max_bytes,5*1024*1024),
            ]:null,'agreed'=>(bool)$agreed,'ticketKey'=>$agreed?$ticket['key']:null,
            'completed'=>$request->session()->has($this->key($request,IndividualRegistration::DONE)) ? ['reference'=>$request->session()->get($this->key($request,IndividualRegistration::DONE))['reference']] : null,
        ])->toResponse($request)->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }

    public function acknowledge(Request $request, IndividualRegistration $service)
    {
        $actor=$this->actor($request);
        $v=$request->validate(['revision'=>'required|string|size:64','privacy'=>'required|accepted','terms'=>'required|accepted','refund'=>'required|accepted']);
        $c=$service->configuration(false,'individual',$actor);
        if (!$c || !hash_equals($c['revision'],$v['revision']))
            throw ValidationException::withMessages(['revision'=>'The registration information changed. Please review it again.']);
        $request->session()->forget($this->key($request,IndividualRegistration::DONE));
        $request->session()->put($this->key($request,IndividualRegistration::TICKET),$service->ticket($c)+['edition'=>$c['edition']->id]);
        return redirect()->route($this->routeName($request,'show'),[],303);
    }

    public function store(Request $request, IndividualRegistration $service)
    {
        $actor=$this->actor($request);
        $ticket=$request->session()->get($this->key($request,IndividualRegistration::TICKET));
        // The random key is bound to the session, not a public lookup credential.
        $done=$request->session()->get($this->key($request,IndividualRegistration::DONE));
        if ($done && \App\Services\WorkflowInput::sameToken($done['key'],$request->input('ticket_key'))) return redirect()->route($this->routeName($request,'show'),[],303);
        $c=$service->configuration(false,'individual',$actor);
        if (!$c || !$service->validTicket($ticket,$c) || !\App\Services\WorkflowInput::sameToken($ticket['key'],$request->input('ticket_key')))
            throw ValidationException::withMessages(['registration'=>'Please read the current agreements before registering.']);
        $v=$request->validate(['additional_answers'=>'nullable|array|max:15','ticket_key'=>'required|uuid','full_name'=>'required|string|max:255','email'=>'required|email:rfc|max:255',
            'contact_number'=>['required','string','max:40','regex:/^[+0-9().\s-]{7,40}$/D'],
            'institution_id'=>'required|integer|min:0','other_institution'=>'required_if:institution_id,0|nullable|string|max:255','institution_address'=>'required|string|max:500','role'=>'required|in:student,faculty,professional,other','role_detail'=>'required_if:role,other|nullable|string|max:255','education_level'=>'required_if:role,student|nullable|string|max:32','program'=>'nullable|string|max:255','year_level'=>'required_if:role,student|nullable|string|max:32',
            'payment_method_id'=>($c['fee']>0?'required':'prohibited').'|nullable|integer','payment_reference'=>($c['fee']>0?'required':'prohibited').'|nullable|string|max:255',
            'payment_amount'=>[$c['fee']>0?'sometimes':'prohibited','nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],
            'receipt'=>($c['fee']>0?'required':'prohibited').'|nullable|file|max:5120']);
        \App\Services\ParticipantDetails::normalize($v,true);
        if(!$actor){Verification::requireEmail($ticket,$c['edition'],'individual',$v['email']);$request->validate(['final_agreement'=>'required|accepted']);}
        if (!\App\Services\WorkflowInput::contactNumber($v['contact_number'])) throw ValidationException::withMessages(['contact_number'=>'Enter a valid contact number.']);
        if ($actor) $v += $request->validate(['internal_category'=>['required',\Illuminate\Validation\Rule::in($service->internalCategories($c))],'internal_reason'=>'required|string|min:10|max:1000','evidence_confirmed'=>'required|accepted','acknowledged_at'=>'required|date_format:Y-m-d\TH:i','evidence'=>'required|file|mimes:pdf|max:5120']);
        $record=$service->submit($v,$ticket,$request->file('receipt'),null,$actor,$actor?$request->file('evidence'):null);
        $request->session()->forget($this->key($request,IndividualRegistration::TICKET));
        $request->session()->put($this->key($request,IndividualRegistration::DONE),['key'=>$ticket['key'],'reference'=>$record->reference_code]);
        return redirect()->route($this->routeName($request,'show'),[],303);
    }

    public function restart(Request $request)
    {
        $this->actor($request);
        $request->session()->forget([$this->key($request,IndividualRegistration::TICKET),$this->key($request,IndividualRegistration::DONE)]);
        return redirect()->route($this->routeName($request,'show'),[],303);
    }

    public function qr(Request $request, IndividualRegistration $service, int $method)
    {
        $actor=$this->actor($request);
        $c=$service->configuration(false,'individual',$actor);
        abort_unless($c && $service->validTicket($request->session()->get($this->key($request,IndividualRegistration::TICKET)),$c),404);
        if(!$actor)abort_unless(Verification::proof($request->session()->get($this->key($request,IndividualRegistration::TICKET)),$c['edition'],'individual'),403);
        $selected=$c['methods']->firstWhere('id',$method);abort_unless(IndividualRegistration::hasPaymentQr($selected),404);$path=$selected->payment_qr_path;
        abort_unless(is_string($path) && preg_match('/\Apayment-qr\/[a-f0-9-]{36}\.png\z/D',$path) && Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->response($path,'payment-qr.png',['Content-Type'=>'image/png','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'],'inline');
    }
}
