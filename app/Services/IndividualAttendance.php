<?php
namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class IndividualAttendance
{
    public function current(bool $lock=false): ?object {
        $q=DB::table('congress_editions')->where('status','published')->where('is_current',true);
        return ($lock?$q->lockForUpdate():$q)->first();
    }
    public function open(object $edition): bool {
        return $edition->status === 'published' && (bool) $edition->is_current
            && $edition->congress_date !== null
            && CarbonImmutable::now('Asia/Manila')->toDateString() === $edition->congress_date;
    }
    /** Called inside the payment approval transaction, after approval is persisted. */
    public function issue(object $registration,int $actor): void {
        $p=$registration->kind==='individual'?DB::table('participants')->where('registration_id',$registration->id)->where('status','active')->lockForUpdate()->sole():null;
        if(DB::table('qr_credentials')->where('registration_id',$registration->id)->whereNull('revoked_at')->exists())
            throw ValidationException::withMessages(['decision'=>'A ticket already exists. Review the registration history.']);
        $token=bin2hex(random_bytes(32));
        DB::table('qr_credentials')->insert(['public_id'=>(string)Str::uuid(),'registration_id'=>$registration->id,
            'congress_edition_id'=>$registration->congress_edition_id,'kind'=>$registration->kind,'participant_id'=>$p?->id,
            'occupant_version'=>$p?->occupant_version,'token_hash'=>hash('sha256',$token),'token_ciphertext'=>Crypt::encryptString($token),
            'issued_at'=>now(),'issued_by'=>$actor]);
        if($registration->kind==='bulk'){
            foreach(DB::table('participants')->where('registration_id',$registration->id)->where('status','active')->lockForUpdate()->get() as $member){
                $this->issuePersonal($registration,$member,$actor);
            }
        }
    }
    public function issuePersonal(object $registration,object $member,int $actor): int {
        $token=bin2hex(random_bytes(32));
        return DB::table('qr_credentials')->insertGetId(['public_id'=>(string)Str::uuid(),'registration_id'=>$registration->id,
            'congress_edition_id'=>$registration->congress_edition_id,'kind'=>'individual','participant_id'=>$member->id,
            'occupant_version'=>$member->occupant_version,'token_hash'=>hash('sha256',$token),'token_ciphertext'=>Crypt::encryptString($token),
            'issued_at'=>now(),'issued_by'=>$actor]);
    }
    public function personalTicket(object $edition,int $participant): ?object {
        return DB::table('qr_credentials as q')->join('registrations as r','r.id','=','q.registration_id')
            ->join('participants as p','p.id','=','q.participant_id')->whereColumn('p.registration_id','r.id')
            ->where('q.kind','individual')->where('q.congress_edition_id',$edition->id)->where('r.congress_edition_id',$edition->id)
            ->leftJoin('attendee_identities as ai',function($j){$j->on('ai.participant_id','=','p.id')->on('ai.occupant_version','=','p.occupant_version');})
            ->where('p.id',$participant)->where('r.status','approved')->where('p.status','active')->whereColumn('p.occupant_version','q.occupant_version')
            ->whereNull('q.revoked_at')->where(fn($q)=>$q->whereNull('q.expires_at')->orWhere('q.expires_at','>',now()))
            ->first(['q.id','q.token_ciphertext','q.token_hash','p.full_name','p.email','p.occupant_version','p.participant_code as reference_code','ai.attendee_code','r.institution_name_snapshot',DB::raw("'individual' as kind"),DB::raw('1 as participant_count')]);
    }
    /** Approval-time codes are independent of attendance QR tickets. Call under the edition lock. */
    public function evaluationCodes(object $registration, int $actor): array {
        $edition=DB::table('congress_editions')->where('id',$registration->congress_edition_id)->first();
        $settings=DB::table('edition_settings')->where('congress_edition_id',$edition->id)->where('status','published')->first();
        // Keep access available through the scheduled evaluation and for private PDF retrieval.
        $expiry=CarbonImmutable::parse($edition->congress_date,'Asia/Manila')->endOfDay()->addDays(30);
        if($settings?->evaluation_closes_at){$close=CarbonImmutable::parse($settings->evaluation_closes_at)->addDays(7);if($close->gt($expiry))$expiry=$close;}
        if($expiry->lte(now()))$expiry=CarbonImmutable::now()->addDays(7);
        $members=DB::table('participants')->where('registration_id',$registration->id)->where('status','active')->lockForUpdate()->get();
        $personal=null;
        foreach($members as $p){
            $id=$this->issueEvaluationCode($p,$expiry,$actor);
            if($registration->kind==='individual')$personal=$id;
        }
        if($registration->kind==='individual')return ['participant_access_credential_id'=>$personal];
        $token=bin2hex(random_bytes(32));
        $id=DB::table('representative_access_credentials')->insertGetId(['public_id'=>(string)Str::uuid(),'registration_id'=>$registration->id,'purpose'=>'member_distribution','recipient_email'=>$registration->contact_email,'token_hash'=>hash('sha256',$token),'token_ciphertext'=>Crypt::encryptString($token),'issued_at'=>now(),'expires_at'=>$expiry,'issued_by'=>$actor]);
        return ['representative_access_credential_id'=>$id];
    }
    private function issueEvaluationCode(object $p, CarbonImmutable $expiry,int $actor): int {
        $token=bin2hex(random_bytes(32));
        return DB::table('participant_access_credentials')->insertGetId(['public_id'=>(string)Str::uuid(),'registration_id'=>$p->registration_id,'participant_id'=>$p->id,'occupant_version'=>$p->occupant_version,'purpose'=>'evaluation','token_hash'=>hash('sha256',$token),'token_ciphertext'=>Crypt::encryptString($token),'issued_at'=>now(),'expires_at'=>$expiry,'issued_by'=>$actor]);
    }
    public function refreshGroupMemberCode(object $registration,int $participant,int $actor): void {
        $group=DB::table('representative_access_credentials')->where('registration_id',$registration->id)->where('purpose','member_distribution')->where('recipient_email',$registration->contact_email)->whereNull('revoked_at')->where('expires_at','>',now())->first();
        if(!$group)return;
        $p=DB::table('participants')->where('registration_id',$registration->id)->where('id',$participant)->where('status','active')->first();
        if($p)$this->issueEvaluationCode($p,CarbonImmutable::parse($group->expires_at),$actor);
    }
    public function ticket(object $edition,int $registration): ?object {
        return DB::table('qr_credentials as q')->join('registrations as r','r.id','=','q.registration_id')
            ->leftJoin('participants as p','p.id','=','q.participant_id')->leftJoin('attendee_identities as ai',function($j){$j->on('ai.participant_id','=','p.id')->on('ai.occupant_version','=','p.occupant_version');})->whereColumn('q.kind','r.kind')
            ->where(fn($q)=>$q->where('q.kind','bulk')->orWhere(fn($q)=>$q->where('q.kind','individual')->whereColumn('p.occupant_version','q.occupant_version')->where('p.status','active')))
            ->where('q.congress_edition_id',$edition->id)->where('r.congress_edition_id',$edition->id)
            ->where('r.id',$registration)->where('r.status','approved')->whereNull('q.revoked_at')->where(fn($q)=>$q->whereNull('q.expires_at')->orWhere('q.expires_at','>',now()))
            ->first(['q.token_ciphertext','q.token_hash','r.kind','r.participant_count',DB::raw('COALESCE(p.full_name,r.contact_name) as full_name'),'r.reference_code','ai.attendee_code','r.institution_name_snapshot']);
    }
    public static function checkpointTable(string $checkpoint): string {
        return match($checkpoint) {
            'entry' => 'attendance_records',
            'am_snack', 'pm_snack' => 'snack_claims',
            default => throw ValidationException::withMessages(['checkpoint'=>'Choose Entry, AM snack or PM snack.']),
        };
    }
    private function checkpointRecords(string $checkpoint) {
        return DB::table(self::checkpointTable($checkpoint))->when($checkpoint!=='entry',fn($q)=>$q->where('checkpoint',$checkpoint));
    }
    private function checkpointFields(string $checkpoint): array {
        return $checkpoint==='entry'?[]:['checkpoint'=>$checkpoint];
    }
    private function checkpointLabel(string $checkpoint): string {
        return match($checkpoint) {'am_snack'=>'AM snack','pm_snack'=>'PM snack',default=>'Entry'};
    }
    public function groupRoster($user,string $token,string $checkpoint='entry'): array {
        return DB::transaction(function()use($user,$token,$checkpoint){
            $table=self::checkpointTable($checkpoint);
            abort_unless(DB::table('users')->where('id',$user->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(),403);
            $e=$this->current(true);abort_unless($e&&$user->can('mritcong.attendance.manage',$e->id),403);abort_unless($this->open($e),409);
            $q=DB::table('qr_credentials')->where('token_hash',hash('sha256',$token))->where('kind','bulk')->where('congress_edition_id',$e->id)->whereNull('revoked_at')->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->first();abort_unless($q,404);
            $r=DB::table('registrations')->where('id',$q->registration_id)->where('congress_edition_id',$e->id)->where('status','approved')->where('kind','bulk')->first();abort_unless($r,404);
            $members=DB::table('participants as p')->where('p.registration_id',$r->id)->where('p.status','active')->orderBy('p.slot_number')->select(['p.id','p.full_name','p.occupant_version'])->selectRaw("EXISTS (SELECT 1 FROM {$table} a WHERE a.participant_id=p.id AND a.occupant_version=p.occupant_version AND a.voided_at IS NULL".($checkpoint==='entry'?'': ' AND a.checkpoint = ?').") AS present",$checkpoint==='entry'?[]:[$checkpoint])->get();
            return ['reference'=>$r->reference_code,'institution'=>$r->institution_name_snapshot,'members'=>$members];
        });
    }
    /** Search only eligible slots in the current edition; no contact details or tokens. */
    public function manualSearch($user,string $term,string $checkpoint='entry'): array {
        $e=$this->current();abort_unless($e&&$user->can('mritcong.attendance.manage',$e->id),403);
        return DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')
            ->leftJoin('attendee_identities as ai',function($j){$j->on('ai.participant_id','=','p.id')->on('ai.occupant_version','=','p.occupant_version');})
            ->leftJoin(self::checkpointTable($checkpoint).' as a',function($j)use($checkpoint){$j->on('a.participant_id','=','p.id')->on('a.occupant_version','=','p.occupant_version')->whereNull('a.voided_at');if($checkpoint!=='entry')$j->where('a.checkpoint',$checkpoint);})
            ->where('r.congress_edition_id',$e->id)->where('r.status','approved')->where('p.status','active')
            ->where(function($q)use($term){foreach(['p.full_name','p.participant_code','ai.attendee_code','r.reference_code','r.institution_name_snapshot'] as $column){$q->orWhereRaw("strpos(lower($column), lower(?)) > 0",[$term]);}})
            ->orderBy('p.full_name')->orderBy('p.id')->limit(51)
            ->get(['p.id','p.full_name','p.participant_code','ai.attendee_code','p.occupant_version','r.reference_code','r.institution_name_snapshot','r.kind','a.id as attendance_id','a.checked_in_at','a.source'])->all();
    }
    /** Manual check-in or one-way void. Both share the QR scanner's edition lock. */
    public function manual($user,int $participant,int $version,string $requestId,string $reason,?int $attendanceId=null,string $checkpoint='entry'): array {
        return DB::transaction(function()use($user,$participant,$version,$requestId,$reason,$attendanceId,$checkpoint){
            $table=self::checkpointTable($checkpoint);$fields=$this->checkpointFields($checkpoint);
            abort_unless(DB::table('users')->where('id',$user->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(),403);
            $e=$this->current(true);abort_unless($e&&$user->can('mritcong.attendance.manage',$e->id),403);
            $operation=$attendanceId===null?'manual_check_in':'correction';
            $fingerprint=hash('sha256',json_encode(array_merge([$operation,$participant,$version,$attendanceId,$reason],$checkpoint==='entry'?[]:[$checkpoint]),JSON_THROW_ON_ERROR));
            $prior=DB::table('attendance_scan_requests')->where('request_id',$requestId)->first();
            if($prior){abort_unless((int)$prior->actor_user_id===(int)$user->id&&(int)$prior->congress_edition_id===(int)$e->id&&hash_equals($prior->request_fingerprint,$fingerprint),409);return json_decode($prior->response_metadata,true,512,JSON_THROW_ON_ERROR);}
            abort_unless($this->open($e),409,'Attendance is closed.');
            $r=DB::table('registrations')->where('congress_edition_id',$e->id)->where('status','approved')->whereIn('id',DB::table('participants')->where('id',$participant)->select('registration_id'))->lockForUpdate()->first();abort_unless($r,404);
            $p=DB::table('participants')->where('id',$participant)->where('registration_id',$r->id)->where('status','active')->lockForUpdate()->first();abort_unless($p,404);
            abort_unless((int)$p->occupant_version===$version,409,'The roster changed. Search again.');
            $active=$this->checkpointRecords($checkpoint)->where('participant_id',$p->id)->whereNull('voided_at')->lockForUpdate()->first();
            $now=now();$state='success';$message=$checkpoint==='entry'?'Attendance recorded.':$this->checkpointLabel($checkpoint).' recorded.';$recordId=null;
            if($attendanceId!==null){
                abort_unless($active&&(int)$active->id===$attendanceId&&(int)$active->occupant_version===$version,409,'The attendance record changed. Search again.');
                if($checkpoint==='entry'){
                abort_if(DB::table('evaluation_submissions')->where('participant_id',$p->id)->exists()||DB::table('certificates')->where('participant_id',$p->id)->exists(),409,'Evaluation or certificate history requires a separate authorized correction.');
                // Revoking unused evaluation access prevents old sessions becoming valid after a new check-in.
                DB::table('participant_access_credentials')->where('participant_id',$p->id)->where('purpose','evaluation')->whereNull('revoked_at')->update(['revoked_at'=>$now,'revoked_by'=>$user->id,'revocation_reason'=>'Erroneous attendance voided']);
                }
                $this->checkpointRecords($checkpoint)->where('id',$active->id)->update(['voided_at'=>$now,'voided_by'=>$user->id,'void_reason'=>$reason]);
                $recordId=$active->id;$message='Mistaken check-in removed. The original record is kept in the history.';
            }elseif($active){$state='already_scanned';$message=$checkpoint==='entry'?'Already checked in.':$this->checkpointLabel($checkpoint).' already recorded.';}
            $result=['result'=>$state,'message'=>$message,'checkpoint'=>$checkpoint];
            $id=DB::table('attendance_scan_requests')->insertGetId(['request_id'=>$requestId,'congress_edition_id'=>$e->id,'actor_user_id'=>$user->id,'operation'=>$operation,'checkpoint'=>$checkpoint,'request_fingerprint'=>$fingerprint,'result'=>$state,'response_metadata'=>json_encode($result,JSON_THROW_ON_ERROR),'created_at'=>$now,'completed_at'=>$now]);
            if($attendanceId===null&&!$active){
                $recordId=DB::table($table)->insertGetId($fields+['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'registration_id'=>$r->id,'participant_id'=>$p->id,'occupant_version'=>$p->occupant_version,'qr_credential_id'=>null,'scan_request_id'=>$id,'source'=>'manual','recorded_by'=>$user->id,'checked_in_at'=>$now,'recorded_at'=>$now,'reason'=>$reason]);
            }
            if($recordId!==null)DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_user_id'=>$user->id,'actor_type'=>'personnel','actor_role'=>'registration_committee','module'=>'attendance','action'=>$checkpoint==='entry'?($attendanceId===null?'attendance.manual_check_in':'attendance.void'):($attendanceId===null?'attendance.snack_recorded':'attendance.snack_removed'),'subject_type'=>$checkpoint==='entry'?'attendance_record':'snack_claim','subject_id'=>(string)$recordId,'result'=>'success','reason'=>$reason,'request_id'=>$requestId,'metadata'=>json_encode(['participant_id'=>$p->id,'occupant_version'=>$version,'checkpoint'=>$checkpoint],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
            return $result;
        },3);
    }
    public function scan($user,string $token,string $requestId,string $source, ?array $selected=null,string $checkpoint='entry'): array {
        return DB::transaction(function()use($user,$token,$requestId,$source,$selected,$checkpoint){
            $table=self::checkpointTable($checkpoint);$fields=$this->checkpointFields($checkpoint);
            abort_unless(DB::table('users')->where('id',$user->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(),403);
            $e=$this->current(true);abort_unless($e && $user->can('mritcong.attendance.manage',$e->id),403);
            $hash=hash('sha256',$token);$fingerprint=hash('sha256',$hash.'|'.$source.($selected===null?'':'|'.json_encode($selected,JSON_THROW_ON_ERROR)).($checkpoint==='entry'?'':'|'.$checkpoint));
            $prior=DB::table('attendance_scan_requests')->where('request_id',$requestId)->first();
            if($prior){abort_unless((int)$prior->actor_user_id===(int)$user->id&&(int)$prior->congress_edition_id===(int)$e->id&&hash_equals($prior->request_fingerprint,$fingerprint),409);return json_decode($prior->response_metadata,true,512,JSON_THROW_ON_ERROR);}
            $now=now();$id=DB::table('attendance_scan_requests')->insertGetId(['request_id'=>$requestId,'congress_edition_id'=>$e->id,
                'actor_user_id'=>$user->id,'operation'=>$selected===null?'qr_scan':'bulk_check_in','checkpoint'=>$checkpoint,'request_fingerprint'=>$fingerprint,'result'=>'pending','created_at'=>$now]);
            $finish=function(string $state,string $message,array $details=[])use($id,$now,$checkpoint){$result=['result'=>$state,'message'=>$message,'checkpoint'=>$checkpoint]+$details;
                DB::table('attendance_scan_requests')->where('id',$id)->update(['result'=>$state,'response_metadata'=>json_encode($result,JSON_THROW_ON_ERROR),'completed_at'=>$now]);return $result;};
            if(!$this->open($e))return $finish('blocked','Attendance is closed.');
            $q=DB::table('qr_credentials')->where('token_hash',$hash)->where('congress_edition_id',$e->id)->whereNull('revoked_at')->lockForUpdate()->first();
            if(!$q||($q->expires_at&&CarbonImmutable::parse($q->expires_at)->lte($now)))return $finish('invalid','Invalid or expired ticket.');
            $r=DB::table('registrations')->where('id',$q->registration_id)->where('congress_edition_id',$e->id)->when($q->kind==='bulk',fn($query)=>$query->where('kind','bulk'))->where('status','approved')->lockForUpdate()->first();
            if($q->kind==='bulk'){
                if(!$r)return $finish('blocked','This group is no longer eligible.');
                if($selected===null)return $finish('selection_required','Select only attendees physically present.',['reference'=>$r->reference_code]);
                $members=DB::table('participants')->where('registration_id',$r->id)->where('status','active')->whereIn('id',array_column($selected,'id'))->lockForUpdate()->get()->keyBy('id');
                foreach($selected as $item)if(!$members->has($item['id'])||(int)$members[$item['id']]->occupant_version!==(int)$item['version'])return $finish('blocked','The roster changed. Scan the group ticket again.');
                $added=0;$already=0;foreach($members as $member){
                    if($this->checkpointRecords($checkpoint)->where('participant_id',$member->id)->whereNull('voided_at')->exists()){$already++;continue;}
                    DB::table($table)->insert($fields+['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'registration_id'=>$r->id,'participant_id'=>$member->id,'occupant_version'=>$member->occupant_version,'qr_credential_id'=>$q->id,'scan_request_id'=>$id,'source'=>$source,'recorded_by'=>$user->id,'checked_in_at'=>$now,'recorded_at'=>$now]);$added++;
                }
                return $finish($added?($already?'partial':'success'):'already_scanned',($checkpoint==='entry'?"$added newly checked in; $already already present.":$this->checkpointLabel($checkpoint).": $added recorded; $already already recorded."),['reference'=>$r->reference_code,'added'=>$added,'already'=>$already]);
            }
            if($selected!==null)return $finish('invalid','Use a group ticket for group check-in.');
            $p=DB::table('participants')->where('id',$q->participant_id)->where('registration_id',$q->registration_id)->where('status','active')->where('occupant_version',$q->occupant_version)->lockForUpdate()->first();
            if(!$r||!$p)return $finish('blocked','This participant is no longer eligible.');
            $prior=$this->checkpointRecords($checkpoint)->where('participant_id',$p->id)->whereNull('voided_at')->first();
            $details=['name'=>$p->full_name,'institution'=>$r->institution_name_snapshot,'reference'=>$r->kind==='bulk'?$p->participant_code:$r->reference_code,
                'attendee_code'=>DB::table('attendee_identities')->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version)->value('attendee_code'),
                'time'=>CarbonImmutable::parse($prior?->checked_in_at??$now)->setTimezone('Asia/Manila')->toIso8601String()];
            if($prior)return $finish('already_scanned',$checkpoint==='entry'?'Already checked in.':$this->checkpointLabel($checkpoint).' already recorded.',$details);
            DB::table($table)->insert($fields+['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'registration_id'=>$r->id,
                'participant_id'=>$p->id,'occupant_version'=>$p->occupant_version,'qr_credential_id'=>$q->id,'scan_request_id'=>$id,'source'=>$source,
                'recorded_by'=>$user->id,'checked_in_at'=>$now,'recorded_at'=>$now]);
            return $finish('success',$checkpoint==='entry'?'Attendance recorded.':$this->checkpointLabel($checkpoint).' recorded.',$details);
        },3);
    }
}
