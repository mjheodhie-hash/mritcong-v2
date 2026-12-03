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
        $s=DB::table('edition_settings')->where('congress_edition_id',$edition->id)->where('status','published')->first();
        $now=CarbonImmutable::now('Asia/Manila');
        return $s && $s->attendance_enabled && $s->attendance_opens_at && $s->attendance_closes_at
            && $now->gte(CarbonImmutable::parse($s->attendance_opens_at)) && $now->lt(CarbonImmutable::parse($s->attendance_closes_at))
            && $now->toDateString()>=$edition->start_date && $now->toDateString()<=$edition->end_date;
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
    }
    public function ticket(object $edition,int $registration): ?object {
        return DB::table('qr_credentials as q')->join('registrations as r','r.id','=','q.registration_id')
            ->leftJoin('participants as p','p.id','=','q.participant_id')->whereColumn('q.kind','r.kind')
            ->where(fn($q)=>$q->where('q.kind','bulk')->orWhere(fn($q)=>$q->where('q.kind','individual')->whereColumn('p.occupant_version','q.occupant_version')->where('p.status','active')))
            ->where('q.congress_edition_id',$edition->id)->where('r.congress_edition_id',$edition->id)
            ->where('r.id',$registration)->where('r.status','approved')->whereNull('q.revoked_at')->where(fn($q)=>$q->whereNull('q.expires_at')->orWhere('q.expires_at','>',now()))
            ->first(['q.token_ciphertext','q.token_hash','r.kind','r.participant_count',DB::raw('COALESCE(p.full_name,r.contact_name) as full_name'),'r.reference_code','r.institution_name_snapshot']);
    }
    public function groupRoster($user,string $token): array {
        return DB::transaction(function()use($user,$token){
            abort_unless(DB::table('users')->where('id',$user->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(),403);
            $e=$this->current(true);abort_unless($e&&$user->can('mritcong.attendance.manage',$e->id),403);abort_unless($this->open($e),409);
            $q=DB::table('qr_credentials')->where('token_hash',hash('sha256',$token))->where('kind','bulk')->where('congress_edition_id',$e->id)->whereNull('revoked_at')->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->first();abort_unless($q,404);
            $r=DB::table('registrations')->where('id',$q->registration_id)->where('congress_edition_id',$e->id)->where('status','approved')->where('kind','bulk')->first();abort_unless($r,404);
            $members=DB::table('participants as p')->where('p.registration_id',$r->id)->where('p.status','active')->orderBy('p.slot_number')->get(['p.id','p.full_name','p.occupant_version',DB::raw("EXISTS (SELECT 1 FROM attendance_records a WHERE a.participant_id=p.id AND a.voided_at IS NULL) AS present")]);
            return ['reference'=>$r->reference_code,'institution'=>$r->institution_name_snapshot,'members'=>$members];
        });
    }
    public function scan($user,string $token,string $requestId,string $source, ?array $selected=null): array {
        return DB::transaction(function()use($user,$token,$requestId,$source,$selected){
            abort_unless(DB::table('users')->where('id',$user->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(),403);
            $e=$this->current(true);abort_unless($e && $user->can('mritcong.attendance.manage',$e->id),403);
            $hash=hash('sha256',$token);$fingerprint=hash('sha256',$hash.'|'.$source.($selected===null?'':'|'.json_encode($selected,JSON_THROW_ON_ERROR)));
            $prior=DB::table('attendance_scan_requests')->where('request_id',$requestId)->first();
            if($prior){abort_unless((int)$prior->actor_user_id===(int)$user->id&&(int)$prior->congress_edition_id===(int)$e->id&&hash_equals($prior->request_fingerprint,$fingerprint),409);return json_decode($prior->response_metadata,true,512,JSON_THROW_ON_ERROR);}
            $now=now();$id=DB::table('attendance_scan_requests')->insertGetId(['request_id'=>$requestId,'congress_edition_id'=>$e->id,
                'actor_user_id'=>$user->id,'operation'=>$selected===null?'qr_scan':'bulk_check_in','request_fingerprint'=>$fingerprint,'result'=>'pending','created_at'=>$now]);
            $finish=function(string $state,string $message,array $details=[])use($id,$now){$result=['result'=>$state,'message'=>$message]+$details;
                DB::table('attendance_scan_requests')->where('id',$id)->update(['result'=>$state,'response_metadata'=>json_encode($result,JSON_THROW_ON_ERROR),'completed_at'=>$now]);return $result;};
            if(!$this->open($e))return $finish('blocked','Attendance is closed.');
            $q=DB::table('qr_credentials')->where('token_hash',$hash)->where('congress_edition_id',$e->id)->whereNull('revoked_at')->lockForUpdate()->first();
            if(!$q||($q->expires_at&&CarbonImmutable::parse($q->expires_at)->lte($now)))return $finish('invalid','Invalid or expired ticket.');
            $r=DB::table('registrations')->where('id',$q->registration_id)->where('congress_edition_id',$e->id)->where('kind',$q->kind)->where('status','approved')->lockForUpdate()->first();
            if($q->kind==='bulk'){
                if(!$r)return $finish('blocked','This group is no longer eligible.');
                if($selected===null)return $finish('selection_required','Select only attendees physically present.',['reference'=>$r->reference_code]);
                $members=DB::table('participants')->where('registration_id',$r->id)->where('status','active')->whereIn('id',array_column($selected,'id'))->lockForUpdate()->get()->keyBy('id');
                foreach($selected as $item)if(!$members->has($item['id'])||(int)$members[$item['id']]->occupant_version!==(int)$item['version'])return $finish('blocked','The roster changed. Scan the group ticket again.');
                $added=0;$already=0;foreach($members as $member){
                    if(DB::table('attendance_records')->where('participant_id',$member->id)->whereNull('voided_at')->exists()){$already++;continue;}
                    DB::table('attendance_records')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'registration_id'=>$r->id,'participant_id'=>$member->id,'occupant_version'=>$member->occupant_version,'qr_credential_id'=>$q->id,'scan_request_id'=>$id,'source'=>$source,'recorded_by'=>$user->id,'checked_in_at'=>$now,'recorded_at'=>$now]);$added++;
                }
                return $finish($added?($already?'partial':'success'):'already_scanned',"$added newly checked in; $already already present.",['reference'=>$r->reference_code,'added'=>$added,'already'=>$already]);
            }
            if($selected!==null)return $finish('invalid','Use a group ticket for group check-in.');
            $p=DB::table('participants')->where('id',$q->participant_id)->where('registration_id',$q->registration_id)->where('status','active')->where('occupant_version',$q->occupant_version)->lockForUpdate()->first();
            if(!$r||!$p)return $finish('blocked','This participant is no longer eligible.');
            $prior=DB::table('attendance_records')->where('participant_id',$p->id)->whereNull('voided_at')->first();
            $details=['name'=>$p->full_name,'institution'=>$r->institution_name_snapshot,'reference'=>$r->reference_code,
                'time'=>CarbonImmutable::parse($prior?->checked_in_at??$now)->setTimezone('Asia/Manila')->toIso8601String()];
            if($prior)return $finish('already_scanned','Already checked in.',$details);
            DB::table('attendance_records')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'registration_id'=>$r->id,
                'participant_id'=>$p->id,'occupant_version'=>$p->occupant_version,'qr_credential_id'=>$q->id,'scan_request_id'=>$id,'source'=>$source,
                'recorded_by'=>$user->id,'checked_in_at'=>$now,'recorded_at'=>$now]);
            return $finish('success','Attendance recorded.',$details);
        },3);
    }
}
