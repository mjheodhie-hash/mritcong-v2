<?php

namespace App\Http\Controllers;

use App\Services\IndividualRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class IndividualRegistrationController extends Controller
{
    public function show(Request $request, IndividualRegistration $service)
    {
        $c=$service->configuration();
        $ticket=$request->session()->get(IndividualRegistration::TICKET);
        $agreed=$c && $service->validTicket($ticket,$c);
        return Inertia::render('public/individual-registration',[
            'configuration'=>$c ? ['title'=>$c['edition']->title,'revision'=>$c['revision'],'fee'=>$c['fee'],
                'policy'=>['title'=>$c['privacy']->title,'version'=>$c['privacy']->version,'content'=>$c['privacy']->content],
                'terms'=>$c['s']->registration_terms,'refund'=>$c['s']->no_refund_policy,
                'institutions'=>$agreed?$c['institutions']:[],
                'methods'=>$agreed?$c['methods']->map(fn($m)=>[
                    'id'=>$m->id,'provider_name'=>$m->provider_name,'account_name'=>$m->account_name,'account_number'=>$m->account_number,
                    'instructions'=>$m->instructions,'qr'=>filled($m->payment_qr_path)?route('individual.qr',$m->id):null]):[],
                'receiptLimit'=>min((int)$c['s']->receipt_max_bytes,5*1024*1024),
            ]:null,'agreed'=>(bool)$agreed,'ticketKey'=>$agreed?$ticket['key']:null,
            'completed'=>$request->session()->has(IndividualRegistration::DONE) ? ['reference'=>$request->session()->get(IndividualRegistration::DONE)['reference']] : null,
        ]);
    }

    public function acknowledge(Request $request, IndividualRegistration $service)
    {
        $v=$request->validate(['revision'=>'required|string|size:64','privacy'=>'required|accepted','terms'=>'required|accepted','refund'=>'required|accepted']);
        $c=$service->configuration();
        if (!$c || !hash_equals($c['revision'],$v['revision']))
            throw ValidationException::withMessages(['revision'=>'The registration information changed. Please review it again.']);
        $request->session()->forget(IndividualRegistration::DONE);
        $request->session()->put(IndividualRegistration::TICKET,$service->ticket($c));
        return redirect()->route('individual.show',[],303);
    }

    public function store(Request $request, IndividualRegistration $service)
    {
        $ticket=$request->session()->get(IndividualRegistration::TICKET);
        // The random key is bound to the session, not a public lookup credential.
        $done=$request->session()->get(IndividualRegistration::DONE);
        if ($done && hash_equals($done['key'],(string)$request->input('ticket_key'))) return redirect()->route('individual.show',[],303);
        $c=$service->configuration();
        if (!$c || !$service->validTicket($ticket,$c) || !hash_equals($ticket['key'],(string)$request->input('ticket_key')))
            throw ValidationException::withMessages(['registration'=>'Please read the current agreements before registering.']);
        $v=$request->validate(['ticket_key'=>'required|uuid','full_name'=>'required|string|max:255','email'=>'required|email:rfc|max:255',
            'contact_number'=>['required','string','max:40','regex:/^[+0-9().\s-]{7,40}$/D'],
            'institution_id'=>'required|integer','role'=>'required|in:student,faculty,professional,other','role_detail'=>'required|string|max:255',
            'payment_method_id'=>'required|integer','payment_reference'=>'required|string|max:255',
            'payment_amount'=>['required','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],
            'receipt'=>'required|file|mimes:pdf,png,jpg,jpeg|max:5120']);
        if (strlen(preg_replace('/\D/','',$v['contact_number'])) < 7) throw ValidationException::withMessages(['contact_number'=>'Enter a valid contact number.']);
        $record=$service->submit($v,$ticket,$request->file('receipt'));
        $request->session()->forget(IndividualRegistration::TICKET);
        $request->session()->put(IndividualRegistration::DONE,['key'=>$ticket['key'],'reference'=>$record->reference_code]);
        return redirect()->route('individual.show',[],303);
    }

    public function restart(Request $request)
    {
        $request->session()->forget([IndividualRegistration::TICKET,IndividualRegistration::DONE]);
        return redirect()->route('individual.show',[],303);
    }

    public function qr(Request $request, IndividualRegistration $service, int $method)
    {
        $c=$service->configuration();
        abort_unless($c && $service->validTicket($request->session()->get(IndividualRegistration::TICKET),$c),404);
        $path=$c['methods']->firstWhere('id',$method)?->payment_qr_path;
        abort_unless(is_string($path) && preg_match('/\Apayment-qr\/[a-f0-9-]{36}\.png\z/D',$path) && Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->response($path,'payment-qr.png',['Content-Type'=>'image/png','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'],'inline');
    }
}
