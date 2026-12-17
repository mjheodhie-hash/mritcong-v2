<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A bulk payment approves slots; a one-use inbox link confirms the current occupant. */
final class BulkMemberVerification
{
    public static function verified(object $p): bool
    {
        return !($p->bulk_verification_required??false) || !empty($p->bulk_email_verified_at);
    }

    public static function eligible(object $r,object $p): bool
    {
        return $r->status==='approved' && $p->status==='active' && (int)$p->registration_id===(int)$r->id && self::verified($p);
    }

    /** All callers hold edition -> registration -> participant locks, including newly inserted rows. */
    public function invite(object $r,object $p,?int $actor=null,bool $resend=false): bool
    {
        if($r->kind!=='bulk'||!in_array($r->status,['pending','on_hold','approved'],true)||$p->status!=='active'
            ||(int)$p->registration_id!==(int)$r->id||!$p->bulk_verification_required||$p->bulk_email_verified_at||!filter_var($p->email,FILTER_VALIDATE_EMAIL))return false;
        $history=DB::table('email_messages')->where('kind','bulk_member_verification')->where('participant_id',$p->id)
            ->where('occupant_version',$p->occupant_version)->where('recipient_email',$p->email);
        if($resend){
            if(!app(CongressDelivery::class)->ready() || (clone $history)->whereIn('status',['pending','sending','retry_wait','uncertain'])->exists()
                || (clone $history)->where('created_at','>',now()->subMinute())->exists() || (clone $history)->where('created_at','>',now()->subDay())->count()>=3)return false;
        }elseif($p->bulk_email_token_hash)return false;
        $token=bin2hex(random_bytes(32));
        DB::table('participants')->where('id',$p->id)->update(['bulk_email_token_hash'=>hash('sha256',$token),'updated_at'=>now()]);
        app(CongressDelivery::class)->bulkMemberInvitation($r,$p,$token,$actor);
        return true;
    }

    /** Superseded unsent messages must not retain usable secrets. */
    public static function cancelPending(int $participant): void
    {
        DB::table('email_messages')->where('kind','bulk_member_verification')->where('participant_id',$participant)
            ->where('status','pending')->update(['status'=>'cancelled','cancelled_at'=>now(),'payload_ciphertext'=>null,
                'payload_purged_at'=>now(),'last_error_code'=>'verification_superseded','updated_at'=>now()]);
    }

    /** Re-resolve the secret under the current-edition lock; a GET or email scanner cannot verify it. */
    public function verify(string $token): ?string
    {
        if(!preg_match('/\A[a-f0-9]{64}\z/D',$token))return null;
        $digest=hash('sha256',$token);
        return DB::transaction(function()use($digest){
            $e=DB::table('congress_editions')->where('is_current',true)->where('status','published')->lockForUpdate()->first();
            if(!$e)return null;
            $candidate=DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')
                ->where('r.congress_edition_id',$e->id)->where('p.bulk_email_token_hash',$digest)->select('p.id','p.registration_id')->first();
            if(!$candidate)return null;
            $r=DB::table('registrations')->where('id',$candidate->registration_id)->where('congress_edition_id',$e->id)->lockForUpdate()->first();
            $p=DB::table('participants')->where('id',$candidate->id)->where('registration_id',$r?->id)->lockForUpdate()->first();
            if(!$r||!$p||$r->kind!=='bulk'||!in_array($r->status,['pending','on_hold','approved'],true)||$p->status!=='active'
                ||!$p->bulk_verification_required||$p->bulk_email_verified_at||!$p->bulk_email_token_hash||!hash_equals($p->bulk_email_token_hash,$digest))return null;
            DB::table('participants')->where('id',$p->id)->update(['bulk_email_verified_at'=>now(),'bulk_email_token_hash'=>null,'updated_at'=>now()]);
            self::cancelPending((int)$p->id);
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_type'=>'public','module'=>'registration','action'=>'participant.bulk_email_verified','subject_type'=>'participant','subject_id'=>(string)$p->id,'result'=>'success','metadata'=>json_encode(['occupant_version'=>$p->occupant_version],JSON_THROW_ON_ERROR),'occurred_at'=>now()]);
            $p=DB::table('participants')->where('id',$p->id)->sole();
            if($r->status==='approved')$this->confirm($r,$p,(int)$r->reviewed_by);
            return $r->status==='approved'?'confirmed':'awaiting_review';
        },3);
    }

    /** Same transition for review-before-verification and verification-before-review. */
    public function confirm(object $r,object $p,int $actor): void
    {
        if(!self::eligible($r,$p)||!$p->bulk_verification_required||$r->kind!=='bulk')return;
        abort_unless($actor>0&&DB::table('attendee_identities')->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version)->exists(),409,'Attendee identity unavailable.');
        $attendance=app(IndividualAttendance::class);
        $q=DB::table('qr_credentials')->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version)->whereNull('revoked_at')->first();
        if(!$q){$id=$attendance->issuePersonal($r,$p,$actor);}
        else{$id=$q->id;}
        if(!DB::table('participant_access_credentials')->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version)->whereNull('revoked_at')->exists())
            $attendance->refreshGroupMemberCode($r,(int)$p->id,$actor);
        // Required member confirmation is independent of the optional representative notice.
        if(!DB::table('email_messages')->where('kind','registration_approved')->where('qr_credential_id',$id)->exists())
            app(CongressDelivery::class)->personalTicket($r,$p,$actor);
    }
}
