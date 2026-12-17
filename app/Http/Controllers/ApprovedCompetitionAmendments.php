<?php

namespace App\Http\Controllers;

use App\Services\CongressDelivery;
use App\Services\IndividualRegistration;
use App\Services\PaymentMethods;
use App\Services\WorkspaceNotice;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Approved entries are never put back through the ordinary registration decision. */
trait ApprovedCompetitionAmendments
{
    private function amendmentError(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function amendmentContext(Request $r, int $entry): array
    {
        $u=$this->actor($r);
        $e=$this->current(true);
        abort_unless($e && $r->user()->can('mritcong.competition.manage',$e->id),403);
        $x=DB::table('competition_registrations')->where('id',$entry)->where('congress_edition_id',$e->id)->lockForUpdate()->first();
        abort_unless($x,404);
        abort_unless($x->status==='approved',409,'Only an approved entry can use this workflow.');
        $cv=DB::table('competition_versions')->where('id',$x->competition_version_id)->first();
        $s=DB::table('edition_settings')->where('id',$x->edition_setting_id)->first();
        abort_unless($cv && $s && $this->supported($cv),409,'Original published rules are unavailable.');
        $members=DB::table('competition_members')->where('competition_registration_id',$entry)->whereNull('removed_at')->orderBy('position')->orderBy('id')->lockForUpdate()->get();
        return [$u,$e,$x,$cv,$s,$members];
    }

    private function amendmentOpen(object $e,object $x,object $cv): void
    {
        $today=CarbonImmutable::now('Asia/Manila')->toDateString();
        abort_unless($e->congress_date >= $today && ($cv->starts_at ? now()->lt(CarbonImmutable::parse($cv->starts_at)) : $e->congress_date > $today)
            && DB::table('competitions')->where('id',$x->competition_id)->where('is_active',true)->exists(),409,'This competition has started or is no longer active.');
    }

    private function amendmentVerifiedContact(object $x): bool
    {
        return DB::table('registration_email_verifications')->where('ticket_key',$x->public_id)
            ->where('congress_edition_id',$x->congress_edition_id)->where('kind','competition')
            ->where('email',strtolower(trim($x->contact_email)))->whereNotNull('verified_at')->exists();
    }

    private function amendmentBalance(object $x): int
    {
        $rows=DB::table('competition_payment_allocations as a')->join('payment_transactions as t','t.id','=','a.payment_transaction_id')
            ->join('competition_payment_claims as c','c.id','=','a.competition_payment_claim_id')
            ->where('a.competition_registration_id',$x->id)->whereNull('a.reversed_at')
            ->get(['a.amount_centavos','a.payment_transaction_id','a.competition_payment_claim_id','t.status','t.verified_amount_centavos','c.status as claim_status','c.receipt_submission_id']);
        $actual=DB::table('competition_payment_allocations')->where('competition_registration_id',$x->id)->whereNull('reversed_at')->count();
        if($actual!==$rows->count())$this->amendmentError('operation','Original payment records require reconciliation.');
        foreach($rows as $row){
            $f=DB::table('competition_submissions')->where('id',$row->receipt_submission_id)->where('competition_registration_id',$x->id)->first();
            if($row->status!=='verified'||$row->claim_status!=='verified'||(int)$row->amount_centavos!==(int)$row->verified_amount_centavos||!$this->receiptValid($f))
                $this->amendmentError('operation','Original verified payment or receipt requires reconciliation.');
        }
        $sum=(int)$rows->sum('amount_centavos');
        if($sum!==(int)$x->amount_due_centavos)$this->amendmentError('operation','Original verified amount differs from the effective fee. Reconcile it first.');
        return $sum;
    }

    /** All member-claiming paths call this under the current congress edition lock.
     * A finalized/declined proposal no longer reserves the attendee.
     */
    private function hasPendingAmendmentReservation(int $competition,int $participant,?int $except=null): bool
    {
        $pending=DB::table('competition_amendments as a')->join('competition_registrations as cr','cr.id','=','a.competition_registration_id')
            ->where('cr.competition_id',$competition)->where('a.status','pending')->whereRaw("a.proposal->>'participant_id' = ?",[(string)$participant]);
        if($except!==null)$pending->where('a.id','<>',$except);
        return $pending->exists();
    }

    private function amendmentRoster(object $e,object $x,object $cv,$members,array $v,?int $amendment=null): array
    {
        $old=$v['operation']==='replace'?$members->first(fn($m)=>(int)$m->id===(int)($v['old_member']??0)):null;
        if($v['operation']==='replace'&&!$old)$this->amendmentError('old_member','Choose a current roster member.');
        $role=$old?$old->member_role:$v['role'];
        $p=$this->eligible($e->id)->where('ai.attendee_code',strtoupper(trim($v['attendee_code'])))->first();
        if(!$p||!$p->attendee_code||(int)$p->institution_id!==(int)$x->institution_id)$this->amendmentError('attendee_code','Choose a confirmed current attendee from the same institution.');
        if(DB::table('competition_members as m')->join('competition_registrations as cr','cr.id','=','m.competition_registration_id')
            ->where('cr.competition_id',$x->competition_id)->whereIn('cr.status',['pending','on_hold','approved'])->where('m.participant_id',$p->id)->whereNull('m.removed_at')->exists())
            $this->amendmentError('attendee_code','This attendee already has an active entry in the competition.');
        if($this->hasPendingAmendmentReservation((int)$x->competition_id,(int)$p->id,$amendment))
            $this->amendmentError('attendee_code','This attendee is already proposed in another pending amendment.');
        $remaining=$members->reject(fn($m)=>$old&&(int)$m->id===(int)$old->id);
        foreach($remaining as $m){
            $current=$this->eligible($e->id)->where('p.id',$m->participant_id)->first();
            if(!$current||!$current->attendee_code||(int)$current->occupant_version!==(int)$m->occupant_version||(int)$current->institution_id!==(int)$x->institution_id)
                $this->amendmentError('operation','A remaining roster member is no longer eligible.');
        }
        $n=$remaining->where('member_role','contestant')->count()+($role==='contestant'?1:0);
        $coaches=$remaining->where('member_role','coach')->count()+($role==='coach'?1:0);
        if(!$this->validSize($cv,$n,$coaches))$this->amendmentError('operation','The proposed roster does not meet the original contestant and coach limits.');
        $pricing=json_decode($x->pricing_snapshot,true,512,JSON_THROW_ON_ERROR);
        if((int)($pricing['fee_centavos']??-1)!==(int)$cv->fee_centavos||($pricing['fee_basis']??null)!==$cv->fee_basis||(int)($pricing['version']??-1)!==(int)$cv->version)
            $this->amendmentError('operation','Original pricing snapshot is unavailable or differs from the saved rules.');
        $due=$this->due($cv,$n);
        if($due<(int)$x->amount_due_centavos || $this->due($cv,$members->where('member_role','contestant')->count())!==(int)$x->amount_due_centavos)
            $this->amendmentError('operation','Fee reduction or inconsistent original pricing requires separate authorized reconciliation.');
        return [$old,$p,$role,$due];
    }

    private function amendmentSnapshot($members): array
    {
        return $members->map(fn($m)=>['id'=>(int)$m->id,'participant_id'=>(int)$m->participant_id,
            'occupant_version'=>(int)$m->occupant_version,'role'=>$m->member_role,'name'=>$m->full_name_snapshot,'position'=>(int)$m->position])->values()->all();
    }

    public function requestAmendment(Request $r,int $entry)
    {
        $e=$this->current();
        abort_unless($e&&$r->user()->can('mritcong.competition.manage',$e->id),403);
        $v=$r->validate(['revision'=>'required|regex:/\A[a-f0-9]{64}\z/D','operation'=>'required|in:add,replace',
            'old_member'=>'required_if:operation,replace|nullable|integer|min:1','role'=>'required_if:operation,add|nullable|in:contestant,coach',
            'attendee_code'=>'required|string|max:40','reason'=>'required|string|min:10|max:1000','confirmed'=>'accepted','evidence'=>'required|file|max:5120',
            'payment_method_id'=>'nullable|integer|min:1','payment_reference'=>'nullable|string|max:255','payment_amount'=>['nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],'receipt'=>'nullable|file|max:5120']);
        $reason=trim($v['reason']);
        if(mb_strlen($reason)<10||preg_match('/[\x00-\x1F\x7F]/u',$reason))$this->amendmentError('reason','Explain the authorized change in at least 10 characters.');
        $paths=[];
        try {
            DB::transaction(function()use($r,$entry,$v,$reason,&$paths){
                [$u,$e,$x,$cv,$s,$members]=$this->amendmentContext($r,$entry);
                $this->amendmentOpen($e,$x,$cv);
                if(!$this->amendmentVerifiedContact($x))$this->amendmentError('operation','A previously verified competition contact is required for this workflow.');
                if(!hash_equals($this->rosterRevision($x,$members),$v['revision']))$this->amendmentError('revision','The roster changed. Refresh and review again.');
                if(DB::table('competition_amendments')->where('competition_registration_id',$entry)->where(fn($q)=>$q->where('status','pending')->orWhere('settlement_status','required'))->exists())
                    $this->amendmentError('operation','Resolve the pending amendment or authorized payment reconciliation before requesting another.');
                if(DB::table('competition_payment_claims')->where('competition_registration_id',$entry)->whereIn('status',['pending','on_hold'])->exists())
                    $this->amendmentError('operation','An unresolved payment claim already exists.');
                $verified=$this->amendmentBalance($x);
                [$old,$p,$role,$due]=$this->amendmentRoster($e,$x,$cv,$members,$v);
                $policy=$this->policy($e->id,'participant');$representative=$this->policy($e->id,'representative');
                abort_unless($policy&&$representative,409,'Published privacy notices are required.');
                $uuid=(string)Str::uuid();
                $delta=$due-(int)$x->amount_due_centavos;
                $claimId=null;
                if($delta>0){
                    $method=$this->methods((int)$s->id)->firstWhere('id',(int)($v['payment_method_id']??0));
                    $reference=IndividualRegistration::reference((string)($v['payment_reference']??''));
                    $amount=filled($v['payment_amount']??null)?IndividualRegistration::centavos($v['payment_amount']):0;
                    if(!$method||$reference===''||$amount<$delta||!$r->hasFile('receipt'))$this->amendmentError('payment_amount','Choose the original authorized method, provide the supplemental reference, actual amount and separate receipt.');
                    [$bytes,$mime,$ext]=$this->receiptBytes($r->file('receipt'),$s);
                    $sha=hash('sha256',$bytes);
                    if(DB::table('competition_submissions')->where('kind','receipt')->where('sha256',$sha)->exists()||DB::table('registration_files')->where('sha256',$sha)->exists())
                        $this->amendmentError('receipt','Use a new receipt, not existing payment evidence.');
                    $path='competition-receipts/'.Str::uuid().'.'.$ext;$paths[]=$path;
                    if(!Storage::disk('local')->put($path,$bytes))$this->amendmentError('receipt','Private receipt storage failed.');
                    $file=DB::table('competition_submissions')->insertGetId(['public_id'=>(string)Str::uuid(),'competition_registration_id'=>$entry,'field_key'=>'amendment_receipt_'.$uuid,'kind'=>'receipt','disk'=>'local','storage_path'=>$path,'original_name'=>Str::limit(basename($r->file('receipt')->getClientOriginalName()),200,''),'mime_type'=>$mime,'size_bytes'=>strlen($bytes),'sha256'=>$sha,'uploaded_by'=>$u->id,'submitted_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
                    $claimId=DB::table('competition_payment_claims')->insertGetId(['public_id'=>(string)Str::uuid(),'competition_registration_id'=>$entry,'edition_payment_method_id'=>$method->id,'receipt_submission_id'=>$file,'submitted_reference'=>$v['payment_reference'],'normalized_reference'=>$reference,'submitted_amount_centavos'=>$amount,'status'=>'pending','submitted_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
                }elseif($r->hasFile('receipt')||filled($v['payment_reference']??null)||filled($v['payment_amount']??null)||filled($v['payment_method_id']??null))$this->amendmentError('receipt','No additional payment is due. Do not submit payment evidence.');
                [$evidence]=$this->saveSupporting($entry,'evidence',$r->file('evidence'),$s,$paths,$u->id,'amendment_authorization_'.$uuid);
                $proposal=['operation'=>$v['operation'],'old_member'=>$old?->id,'role'=>$role,'attendee_code'=>$p->attendee_code,'participant_id'=>(int)$p->id,
                    'occupant_version'=>(int)$p->occupant_version,'name'=>$p->full_name,'before'=>$this->amendmentSnapshot($members),'version'=>(int)$cv->id,
                    'participant_policy'=>[$policy->id,$policy->content_hash],'representative_policy'=>[$representative->id,$representative->content_hash]];
                DB::table('competition_amendments')->insert(['public_id'=>$uuid,'competition_registration_id'=>$entry,'congress_edition_id'=>$e->id,'base_revision'=>$v['revision'],'proposal'=>json_encode($proposal,JSON_THROW_ON_ERROR),'previous_due'=>$x->amount_due_centavos,'proposed_due'=>$due,'previous_verified'=>$verified,'evidence_submission_id'=>$evidence,'supplement_claim_id'=>$claimId,'requested_by'=>$u->id,'reason'=>$reason,'requested_at'=>now()]);
                $this->audit($u->id,$e->id,'competition.amendment_requested','competition_registration',$entry,$reason);
            });
        }catch(\Throwable $ex){foreach($paths as $path)Storage::disk('local')->delete($path);throw $ex;}
        WorkspaceNotice::success('Amendment requested. The original approved roster and payment remain effective.');
        return redirect('/manage/competitions');
    }

    private function amendmentDocuments(object $x,object $cv,object $a): void
    {
        $files=DB::table('competition_submissions')->where('competition_registration_id',$x->id)->whereNull('superseded_at')->get();
        $evidence=$files->firstWhere('id',$a->evidence_submission_id);
        if(!$evidence||$evidence->kind!=='evidence'||!$this->privateSubmissionValid($evidence))$this->amendmentError('documents_confirmed','Amendment authorization is missing or altered.');
        $required=$this->requirements($cv);
        if($x->source==='internal')$required[]='evidence';
        $previousEvidence=DB::table('competition_amendments')->where('competition_registration_id',$x->id)->where('status','approved')->pluck('evidence_submission_id')->map(fn($id)=>(int)$id)->all();
        $originals=$files->filter(fn($f)=>in_array($f->field_key,$required,true)||$this->correctionEvidence($f)||in_array((int)$f->id,$previousEvidence,true));
        if(array_diff($previousEvidence,$originals->pluck('id')->all()))$this->amendmentError('documents_confirmed','Earlier approved amendment evidence is missing.');
        if(array_diff($required,$originals->pluck('field_key')->all()))$this->amendmentError('documents_confirmed','Original required evidence is missing.');
        foreach($originals as $f){
            if($f->review_status!=='verified'||($f->kind==='drive_video'?(!$this->drive($f->external_url)||!$f->sharing_confirmed_at||!$f->permissions_confirmed_at):!$this->privateSubmissionValid($f)))
                $this->amendmentError('documents_confirmed','Original supporting evidence is invalid or altered.');
        }
    }

    private function amendmentAllocate(object $a,object $x,object $u,array $v): void
    {
        $claim=DB::table('competition_payment_claims')->where('id',$a->supplement_claim_id)->where('competition_registration_id',$x->id)->lockForUpdate()->first();
        $delta=(int)$a->proposed_due-(int)$a->previous_due;
        $file=$claim?DB::table('competition_submissions')->where('id',$claim->receipt_submission_id)->where('competition_registration_id',$x->id)->first():null;
        $method=$claim?DB::table('edition_payment_methods')->where('id',$claim->edition_payment_method_id)->where('edition_setting_id',$x->edition_setting_id)->first():null;
        if(!$claim||$claim->status!=='pending'||!$method||!$this->receiptValid($file)||!($v['payment_confirmed']??false)||blank($v['verified_reference']??null)||blank($v['verified_amount']??null)||blank($v['verified_paid_at']??null))
            $this->amendmentError('payment_confirmed','Independently verify the intact supplemental receipt and payment details.');
        $amount=IndividualRegistration::centavos($v['verified_amount']);
        $ref=IndividualRegistration::reference($v['verified_reference']);
        $paid=CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$v['verified_paid_at'],'Asia/Manila')->utc();
        if($amount!==$delta||(int)$claim->submitted_amount_centavos!==$delta||$ref===''||$ref!==$claim->normalized_reference||$paid->gt(now()))
            $this->amendmentError('verified_amount','Verify the exact outstanding fee, receipt reference and non-future payment date. Overpayments require separate reconciliation.');
        $fingerprint=PaymentMethods::fingerprint($method);
        if(DB::table('payment_transactions')->where('account_fingerprint',$fingerprint)->where('normalized_reference',$ref)->exists())
            $this->amendmentError('verified_reference','This payment reference has already been verified.');
        if(DB::table('registration_files as f')->join('payment_claims as c','c.receipt_file_id','=','f.id')->where('c.status','verified')->where('f.sha256',$file->sha256)->exists()||DB::table('competition_submissions as f')->join('competition_payment_claims as c','c.receipt_submission_id','=','f.id')->where('c.status','verified')->where('f.sha256',$file->sha256)->exists())
            $this->amendmentError('payment_confirmed','This receipt has already been used for a verified payment.');
        $now=now();
        $tx=DB::table('payment_transactions')->insertGetId(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$x->congress_edition_id,'edition_payment_method_id'=>$method->id,'provider_name'=>$method->provider_name,'account_fingerprint'=>$fingerprint,'verified_reference'=>$v['verified_reference'],'normalized_reference'=>$ref,'verified_amount_centavos'=>$amount,'paid_at'=>$paid,'verified_by'=>$u->id,'verified_at'=>$now,'verification_notes'=>$v['reason'],'status'=>'verified','created_at'=>$now,'updated_at'=>$now]);
        DB::table('competition_payment_allocations')->insert(['payment_transaction_id'=>$tx,'competition_registration_id'=>$x->id,'congress_edition_id'=>$x->congress_edition_id,'competition_payment_claim_id'=>$claim->id,'amount_centavos'=>$amount,'allocated_by'=>$u->id,'allocated_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
        DB::table('competition_payment_claims')->where('id',$claim->id)->update(['status'=>'verified','reviewed_by'=>$u->id,'reviewed_at'=>$now,'review_reason'=>$v['reason'],'updated_at'=>$now]);
        DB::table('competition_submissions')->where('id',$file->id)->update(['review_status'=>'verified','reviewed_by'=>$u->id,'reviewed_at'=>$now,'review_notes'=>$v['reason'],'updated_at'=>$now]);
    }

    public function decideAmendment(Request $r,int $entry,int $amendment)
    {
        $e=$this->current();abort_unless($e&&$r->user()->can('mritcong.competition.manage',$e->id),403);
        $v=$r->validate(['decision'=>'required|in:approved,rejected','reason'=>'required|string|min:10|max:1000','confirmed'=>'accepted','documents_confirmed'=>'nullable|boolean','payment_confirmed'=>'nullable|boolean',
            'verified_reference'=>'nullable|string|max:255','verified_amount'=>['nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],'verified_paid_at'=>'nullable|date_format:Y-m-d\TH:i']);
        $v['reason']=trim($v['reason']);
        if(mb_strlen($v['reason'])<10||preg_match('/[\x00-\x1F\x7F]/u',$v['reason']))$this->amendmentError('reason','Enter a clear decision reason.');
        DB::transaction(function()use($r,$entry,$amendment,$v){
            [$u,$e,$x,$cv,$s,$members]=$this->amendmentContext($r,$entry);
            $a=DB::table('competition_amendments')->where('id',$amendment)->where('competition_registration_id',$entry)->lockForUpdate()->first();
            abort_unless($a,404);abort_unless($a->status==='pending',409,'This amendment already has a final decision.');
            if((int)$a->proposed_due!==(int)$a->previous_due&&(int)$a->requested_by===(int)$u->id)$this->amendmentError('decision','A different Competition Committee member must review payment-changing amendments.');
            if(!$this->amendmentVerifiedContact($x))$this->amendmentError('decision','The verified competition contact is unavailable.');
            $proposal=json_decode($a->proposal,true,512,JSON_THROW_ON_ERROR);
            $effective=null;$settlement='none';$now=now();
            if($v['decision']==='approved'){
                $this->amendmentOpen($e,$x,$cv);
                if(!hash_equals($a->base_revision,$this->rosterRevision($x,$members))||(int)$a->previous_due!==(int)$x->amount_due_centavos)
                    $this->amendmentError('decision','The effective entry changed. Decline this stale proposal and request a fresh one.');
                $verified=$this->amendmentBalance($x);
                [$old,$p,$role,$due]=$this->amendmentRoster($e,$x,$cv,$members,$proposal,$amendment);
                $policy=$this->policy($e->id,'participant');$representative=$this->policy($e->id,'representative');
                if(!$policy||!$representative||$proposal['participant_policy']!==[$policy->id,$policy->content_hash]||$proposal['representative_policy']!==[$representative->id,$representative->content_hash])
                    $this->amendmentError('documents_confirmed','Privacy notice changed. Decline and obtain fresh authorization.');
                if((int)$p->id!==$proposal['participant_id']||(int)$p->occupant_version!==$proposal['occupant_version']||$due!==(int)$a->proposed_due||$verified!==(int)$a->previous_verified)
                    $this->amendmentError('decision','The proposed identity or amount changed. Decline and request a fresh amendment.');
                if(!($v['documents_confirmed']??false))$this->amendmentError('documents_confirmed','Confirm original requirements and signed amendment authorization.');
                $this->amendmentDocuments($x,$cv,$a);
                if($a->supplement_claim_id)$this->amendmentAllocate($a,$x,$u,$v);
                if($old)DB::table('competition_members')->where('id',$old->id)->update(['removed_at'=>$now,'removed_by'=>$u->id,'removal_reason'=>$a->reason,'updated_at'=>$now]);
                $position=$old?(int)$old->position:1+(int)DB::table('competition_members')->where('competition_registration_id',$entry)->max('position');
                DB::table('competition_members')->insert(['competition_registration_id'=>$entry,'congress_edition_id'=>$e->id,'participant_id'=>$p->id,'registration_id'=>$p->registration_id,'occupant_version'=>$p->occupant_version,'full_name_snapshot'=>$p->full_name,'member_role'=>$role,'position'=>$position,'added_by'=>$u->id,'added_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
                DB::table('competition_registrations')->where('id',$entry)->update(['amount_due_centavos'=>$due,'updated_at'=>$now]);
                DB::table('competition_submissions')->where('id',$a->evidence_submission_id)->update(['review_status'=>'verified','reviewed_by'=>$u->id,'reviewed_at'=>$now,'review_notes'=>$v['reason'],'updated_at'=>$now]);
                $effective=json_encode(['roster'=>$this->amendmentSnapshot(DB::table('competition_members')->where('competition_registration_id',$entry)->whereNull('removed_at')->orderBy('position')->orderBy('id')->get()),'due'=>$due,'verified'=>$due],JSON_THROW_ON_ERROR);
            }else{
                if($a->supplement_claim_id){
                    DB::table('competition_payment_claims')->where('id',$a->supplement_claim_id)->where('status','pending')->update(['status'=>'on_hold','reviewed_by'=>$u->id,'reviewed_at'=>$now,'review_reason'=>'Amendment declined; supplemental evidence requires authorized reconciliation.','updated_at'=>$now]);
                    $settlement='required';
                }
                DB::table('competition_submissions')->where('id',$a->evidence_submission_id)->update(['review_status'=>'rejected','reviewed_by'=>$u->id,'reviewed_at'=>$now,'review_notes'=>$v['reason'],'updated_at'=>$now]);
            }
            DB::table('competition_amendments')->where('id',$amendment)->update(['status'=>$v['decision'],'settlement_status'=>$settlement,'decided_by'=>$u->id,'decision_reason'=>$v['reason'],'decided_at'=>$now,'effective_snapshot'=>$effective]);
            $this->audit($u->id,$e->id,'competition.amendment_'.$v['decision'],'competition_registration',$entry,$v['reason']);
            if(DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->value('approval_email_enabled')){
                $delivery=app(CongressDelivery::class);
                if(!$delivery->ready())$this->amendmentError('decision','Email delivery is not ready. Restore it before deciding.');
                $delivery->competitionAmendmentDecision($x,$amendment,$v['decision'],(int)$u->id);
            }
        });
        WorkspaceNotice::success('Amendment decision saved. Check delivery and any payment reconciliation hold.');
        return redirect('/manage/competitions');
    }

    public function supplementalReceipt(Request $r,int $entry,int $amendment)
    {
        $e=$this->current();abort_unless($e&&$r->user()->can('mritcong.competition.manage',$e->id),403);
        $f=DB::table('competition_amendments as a')->join('competition_payment_claims as c','c.id','=','a.supplement_claim_id')
            ->join('competition_submissions as f','f.id','=','c.receipt_submission_id')->where('a.congress_edition_id',$e->id)->where('a.competition_registration_id',$entry)->where('a.id',$amendment)->first(['f.*']);
        abort_unless($this->receiptValid($f),404);
        return Storage::disk('local')->download($f->storage_path,'supplemental-receipt.'.pathinfo($f->storage_path,PATHINFO_EXTENSION),['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    private function amendmentPresentation(object $entry): array
    {
        $x=DB::table('competition_registrations')->where('id',$entry->id)->first();
        $cv=DB::table('competition_versions')->where('id',$x->competition_version_id)->first();
        $history=DB::table('competition_amendments as a')->leftJoin('competition_payment_claims as c','c.id','=','a.supplement_claim_id')
            ->leftJoin('users as requester','requester.id','=','a.requested_by')->leftJoin('users as reviewer','reviewer.id','=','a.decided_by')
            ->leftJoin('edition_payment_methods as m','m.id','=','c.edition_payment_method_id')
            ->where('a.competition_registration_id',$entry->id)->orderByDesc('a.id')
            ->get(['a.id','a.public_id','a.proposal','a.status','a.settlement_status','a.previous_due','a.proposed_due','a.previous_verified','a.evidence_submission_id','a.supplement_claim_id','a.requested_by','a.reason','a.decision_reason','a.requested_at','a.decided_at','requester.name as requester','reviewer.name as reviewer','c.submitted_amount_centavos','c.submitted_reference','m.provider_name','m.account_name','m.account_number'])
            ->map(function($a){$a->proposal=json_decode($a->proposal,true,512,JSON_THROW_ON_ERROR);return $a;})->all();
        return ['history'=>$history,'contact_verified'=>$this->amendmentVerifiedContact($x),'fee_basis'=>$cv->fee_basis,'fee_centavos'=>(int)$cv->fee_centavos,
            'methods'=>$this->methods((int)$x->edition_setting_id)->map(fn($m)=>['id'=>$m->id,'label'=>$m->provider_name.' · '.$m->account_name.' · '.$m->account_number])->values()->all()];
    }
}
