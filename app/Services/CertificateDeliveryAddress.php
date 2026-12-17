<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

/** The evaluation record is bound to the current occupant, never to a representative's address. */
final class CertificateDeliveryAddress
{
    public static function submission(object $participant): ?object
    {
        return DB::table('evaluation_submissions as s')->join('attendance_records as a','a.id','=','s.attendance_record_id')
            ->where('s.participant_id',$participant->id)->where('s.registration_id',$participant->registration_id)
            ->where('s.occupant_version',$participant->occupant_version)->whereColumn('a.occupant_version','s.occupant_version')
            ->whereNull('s.voided_at')->whereNull('a.voided_at')->select('s.*')->first();
    }
    public static function registeredEmailVerified(object $participant): bool
    {
        if(empty($participant->email))return false;
        if(($participant->bulk_verification_required??false) && !empty($participant->bulk_email_verified_at))return true;
        if(DB::table('registrations as r')->join('registration_email_verifications as v','v.congress_edition_id','=','r.congress_edition_id')->where('r.id',$participant->registration_id)->where('v.kind','evaluation')->where('v.participant_id',$participant->id)->where('v.occupant_version',$participant->occupant_version)->where('v.email',RegistrationEmailVerification::normalize($participant->email))->whereNotNull('v.verified_at')->exists())return true;
        if((int)$participant->occupant_version!==1)return false;
        return DB::table('registrations as r')->join('registration_email_verifications as v','v.ticket_key','=','r.public_id')->where('r.id',$participant->registration_id)->where('r.kind','individual')->where('v.kind','individual')->whereColumn('v.congress_edition_id','r.congress_edition_id')->whereRaw('v.email=lower(r.contact_email)')->where('v.email',RegistrationEmailVerification::normalize($participant->email))->whereNotNull('v.verified_at')->exists();
    }
    public static function destination(object $participant, ?object $submission): ?string
    {
        if (!$submission) return null;
        $email=$submission->certificate_delivery_email!==null
            ? ($submission->certificate_delivery_verified_at ? $submission->certificate_delivery_email : null)
            : (self::registeredEmailVerified($participant)?$participant->email:null);
        return filter_var($email,FILTER_VALIDATE_EMAIL)?$email:null;
    }
    public static function allowed(object $edition, string $email, object $participant): bool
    {
        return QaMailPolicy::permitsMessage((object)['kind'=>'email_verification','congress_edition_id'=>$edition->id,'recipient_email'=>$email,'created_at'=>now(),'recipient_type'=>'member','participant_id'=>$participant->id,'registration_id'=>$participant->registration_id,'occupant_version'=>$participant->occupant_version],$edition);
    }
}
