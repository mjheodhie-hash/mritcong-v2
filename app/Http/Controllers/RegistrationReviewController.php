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
        $search=trim((string)$request->query('search',''));
        $status=(string)$request->query('status','all');
        abort_unless(mb_strlen($search)<=100 && in_array($status,['all','pending','on_hold','approved','rejected','cancelled'],true),422);
        $rows=$e ? DB::table('registrations as r')->join('payment_claims as c','c.registration_id','=','r.id')
            ->leftJoin('edition_payment_methods as m','m.id','=','c.edition_payment_method_id')
            ->where('r.congress_edition_id',$e->id)
            ->whereNotIn('c.status',['superseded'])
            ->when($status!=='all',fn($q)=>$q->where('r.status',$status))
            ->when($search!=='',fn($q)=>$q->where(function($q)use($search){
                $q->where('r.reference_code','ilike','%'.$search.'%')->orWhere('r.contact_name','ilike','%'.$search.'%')
                  ->orWhere('r.contact_email','ilike','%'.$search.'%');
            }))
            ->orderByDesc('r.id')->paginate(25,['r.id','r.reference_code','r.contact_name','r.contact_email','r.contact_number',
                DB::raw("(SELECT status FROM email_messages em WHERE em.registration_id=r.id AND em.kind='registration_approved' ORDER BY em.id DESC LIMIT 1) AS email_status"),'r.kind','r.participant_count' ,'r.paid_slots','r.free_slots','r.declared_faculty_count','r.institution_name_snapshot','r.status','r.amount_due_centavos','r.review_reason','c.submitted_reference','c.submitted_amount_centavos',
                'c.id as claim_id','c.receipt_file_id','m.provider_name','m.account_name','m.account_number',DB::raw("EXISTS (SELECT 1 FROM qr_credentials q WHERE q.registration_id = r.id AND q.revoked_at IS NULL AND (q.expires_at IS NULL OR q.expires_at > CURRENT_TIMESTAMP)) AS has_ticket")])->withQueryString() : null;
        $canReview=$e && ($request->user()->can('mritcong.registration.manage',$e->id)||$request->user()->can('mritcong.finance.reconcile',$e->id));
        return Inertia::render('admin/registration-review',[
            'edition'=>$e?->title,'rows'=>$rows,'search'=>$search,'status'=>$status,'canReview'=>(bool)$canReview,
        ]);
    }

    public function roster(Request $request,int $registration)
    {
        $e=$this->edition($request);abort_unless($e,404);
        $r=DB::table('registrations')->where('id',$registration)->where('congress_edition_id',$e->id)->where('kind','bulk')->first();abort_unless($r,404);
        return response()->json(DB::table('participants')->where('registration_id',$r->id)->orderBy('slot_number')->get(['id','full_name','email','contact_number','role','fee_class','status']))->header('Cache-Control','private, no-store');
    }

    public function rosterFile(Request $request,int $registration)
    {
        $e=$this->edition($request);abort_unless($e,404);
        $f=DB::table('registration_files as f')->join('registrations as r','r.id','=','f.registration_id')->where('r.congress_edition_id',$e->id)->where('r.id',$registration)->where('f.kind','roster')->first(['f.storage_path','f.disk','f.sha256']);
        abort_unless($f&&$f->disk==='local'&&preg_match('/\Aregistration-rosters\/[a-f0-9-]{36}\.(csv|xlsx)\z/D',$f->storage_path)&&Storage::disk('local')->exists($f->storage_path),404);
        return Storage::disk('local')->download($f->storage_path,'original-roster.'.pathinfo($f->storage_path,PATHINFO_EXTENSION),['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function receipt(Request $request, int $registration, int $file)
    {
        $e=$this->edition($request);
        abort_unless($e,404);
        $row=DB::table('registration_files as f')->join('registrations as r','r.id','=','f.registration_id')
            ->where('r.congress_edition_id',$e->id)->where('r.id',$registration)->where('f.id',$file)
            ->where('f.kind','receipt')->first(['f.disk','f.storage_path','f.mime_type','f.sha256']);
        abort_unless($row && $row->disk==='local' && preg_match('/\Aregistration-receipts\/[a-f0-9-]{36}\.(pdf|png|jpg)\z/D',$row->storage_path)
            && Storage::disk('local')->exists($row->storage_path),404);
        return Storage::disk('local')->download($row->storage_path,'receipt.'.pathinfo($row->storage_path,PATHINFO_EXTENSION),
            ['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function review(Request $request, int $registration)
    {
        $v=$request->validate(['decision'=>'required|in:approved,rejected,on_hold','claim_id'=>'required|integer','reason'=>'required|string|max:1000',
            'verified_reference'=>'required_if:decision,approved|nullable|string|max:255',
            'verified_amount'=>['required_if:decision,approved','nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],
            'verified_paid_at'=>'required_if:decision,approved|nullable|date_format:Y-m-d\TH:i',
            'confirmed'=>'exclude_unless:decision,approved|required|accepted']);
        DB::transaction(function()use($request,$registration,$v){
            $actor=DB::table('users')->where('id',$request->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($actor,403);
            $e=$this->edition($request,true); abort_unless($e,404);
            abort_unless($request->user()->can('mritcong.registration.manage',$e->id)||$request->user()->can('mritcong.finance.reconcile',$e->id),403);
            $r=DB::table('registrations')->where('id',$registration)->where('congress_edition_id',$e->id)->lockForUpdate()->first();
            abort_unless($r,404);
            $c=DB::table('payment_claims')->where('id',$v['claim_id'])->where('registration_id',$r->id)->lockForUpdate()->first();
            if (!$c || !in_array($c->status,['pending','on_hold'],true)||!in_array($r->status,['pending','on_hold'],true))
                throw ValidationException::withMessages(['decision'=>'This registration has already been reviewed. Reload the list.']);
            $setting=DB::table('edition_settings')->where('id',$r->edition_setting_id)->first();
            $now=now(); $decision=$v['decision'];
            if ($decision==='approved') {
                if ($r->kind==='bulk') {
                    $f=DB::table('registration_files')->where('registration_id',$r->id)->where('kind','roster')->sole();
                    if($f->disk!=='local'||!preg_match('/\Aregistration-rosters\/[a-f0-9-]{36}\.(csv|xlsx)\z/D',$f->storage_path)||!Storage::disk('local')->exists($f->storage_path))throw ValidationException::withMessages(['decision'=>'Original roster is missing.']);
                    $bytes=Storage::disk('local')->get($f->storage_path);
                    if(!hash_equals($f->sha256,hash('sha256',$bytes)))throw ValidationException::withMessages(['decision'=>'Original roster failed integrity verification.']);
                    $setting=\App\Models\EditionSetting::findOrFail($r->edition_setting_id);
                    $metadata=json_decode($r->additional_fields??'{}',true,512,JSON_THROW_ON_ERROR);
                    $format=pathinfo($f->storage_path,PATHINFO_EXTENSION);
                    if($format!==($metadata['roster_format']??'csv'))throw ValidationException::withMessages(['decision'=>'Original roster format changed.']);
                    $members=\App\Services\BulkRoster::parseBytes($bytes,['s'=>$setting],$metadata['roster_mapping']??null,$format,$metadata['roster_worksheet']??null);
                    $saved=DB::table('participants')->where('registration_id',$r->id)->orderBy('slot_number')->get();
                    if(count($members)!==(int)$r->participant_count||$saved->count()!==count($members))throw ValidationException::withMessages(['decision'=>'Roster count changed.']);
                    foreach($members as $i=>$member)if($saved[$i]->full_name!==$member['full_name']||$saved[$i]->role!==$member['role']||$saved[$i]->role_detail!==$member['role_detail']||$saved[$i]->email!==($member['email']?mb_strtolower($member['email']):null)||$saved[$i]->contact_number!==$member['contact_number'])throw ValidationException::withMessages(['decision'=>'Roster no longer matches the original evidence.']);
                }

                $current=DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->first();
                if (!$current || ($current->approval_email_enabled && !app(\App\Services\CongressDelivery::class)->ready()))
                    throw ValidationException::withMessages(['decision'=>'Automatic approval email is enabled but delivery is not ready. Restore delivery readiness or publish a version with email disabled.']);
                $method=DB::table('edition_payment_methods')->where('id',$c->edition_payment_method_id)->where('edition_setting_id',$r->edition_setting_id)->first();
                $file=DB::table('registration_files')->where('id',$c->receipt_file_id)->where('registration_id',$r->id)->first();
                if (!$method || !$file || $file->disk!=='local' || !Storage::disk('local')->exists($file->storage_path)
                    || !hash_equals($file->sha256,hash('sha256',Storage::disk('local')->get($file->storage_path))))
                    throw ValidationException::withMessages(['decision'=>'The original payment evidence is unavailable or changed.']);
                $ref=IndividualRegistration::reference($v['verified_reference']);
                $amount=IndividualRegistration::centavos($v['verified_amount']);
                $paid=\Carbon\CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$v['verified_paid_at'],'Asia/Manila')->utc();
                if ($ref==='' || $amount < (int)$r->amount_due_centavos || $paid->gt($now))
                    throw ValidationException::withMessages(['verified_amount'=>'Verify the correct reference, sufficient amount and actual payment date.']);
                $fingerprint=hash('sha256',IndividualRegistration::normalize($method->provider_name).'|'.IndividualRegistration::reference($method->account_number));
                if (DB::table('payment_transactions')->where('account_fingerprint',$fingerprint)->where('normalized_reference',$ref)->exists())
                    throw ValidationException::withMessages(['verified_reference'=>'This verified payment reference is already recorded. Do not approve it twice.']);
                $transaction=DB::table('payment_transactions')->insertGetId(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,
                    'edition_payment_method_id'=>$method->id,'provider_name'=>$method->provider_name,'account_fingerprint'=>$fingerprint,
                    'verified_reference'=>$v['verified_reference'],'normalized_reference'=>$ref,'verified_amount_centavos'=>$amount,'paid_at'=>$paid,
                    'verified_by'=>$actor->id,'verified_at'=>$now,'verification_notes'=>$v['reason'],'status'=>'verified','created_at'=>$now,'updated_at'=>$now]);
                DB::table('payment_allocations')->insert(['payment_transaction_id'=>$transaction,'registration_id'=>$r->id,'congress_edition_id'=>$e->id,
                    'payment_claim_id'=>$c->id,'amount_centavos'=>$r->amount_due_centavos,'allocated_by'=>$actor->id,'allocated_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            }
            DB::table('payment_claims')->where('id',$c->id)->update(['status'=>$decision==='approved'?'verified':$decision,
                'reviewed_by'=>$actor->id,'reviewed_at'=>$now,'review_reason'=>$v['reason'],'updated_at'=>$now]);
            DB::table('registrations')->where('id',$r->id)->update(['status'=>$decision,'reviewed_by'=>$actor->id,'reviewed_at'=>$now,
                'review_reason'=>$v['reason'],'approved_at'=>$decision==='approved'?$now:null,'updated_at'=>$now]);
            if ($decision==='approved') { app(\App\Services\IndividualAttendance::class)->issue($r,(int)$actor->id); if($current->approval_email_enabled)app(\App\Services\CongressDelivery::class)->ticket($r,(int)$actor->id); }
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_user_id'=>$actor->id,
                'actor_type'=>'personnel','actor_role'=>$actor->account_type,'module'=>'registration','action'=>'registration.'.$decision,
                'subject_type'=>'registration','subject_id'=>(string)$r->id,'result'=>'success','reason'=>$v['reason'],
                'metadata'=>json_encode(['claim_id'=>$c->id,'previous_status'=>$r->status],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        });
        return back(303);
    }
}
