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
    public static function destination(object $participant, ?object $submission): ?string
    {
        if (!$submission) return null;
        $email=$submission->certificate_delivery_email!==null
            ? ($submission->certificate_delivery_verified_at ? $submission->certificate_delivery_email : null)
            : $participant->email;
        return filter_var($email,FILTER_VALIDATE_EMAIL)?$email:null;
    }
    public static function allowed(object $edition, string $email, object $participant): bool
    {
        return QaMailPolicy::permitsMessage((object)['kind'=>'email_verification','congress_edition_id'=>$edition->id,'recipient_email'=>$email,'created_at'=>now(),'recipient_type'=>'member','participant_id'=>$participant->id,'registration_id'=>$participant->registration_id,'occupant_version'=>$participant->occupant_version],$edition);
    }
}
