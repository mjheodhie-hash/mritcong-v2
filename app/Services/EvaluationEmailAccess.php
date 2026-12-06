<?php
namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The public URL is not a credential. Only a fresh mailbox challenge authorizes a single attendee. */
final class EvaluationEmailAccess
{
    public const SESSION = 'evaluation.email_ticket';
    public const KIND = 'evaluation';

    public static function candidate(object $edition, string $email): ?object
    {
        $matches = DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')
            ->where('r.congress_edition_id',$edition->id)->where('r.status','approved')->where('p.status','active')
            ->whereRaw('lower(btrim(p.email)) = ?', [RegistrationEmailVerification::normalize($email)])
            ->limit(2)->get(['p.*']);
        // Never guess which person owns an ambiguous address, even if only one has checked in.
        if ($matches->count() !== 1) return null;
        $p = $matches->first();
        if (!DB::table('attendance_records')->where('registration_id',$p->registration_id)->where('participant_id',$p->id)
            ->where('congress_edition_id',$edition->id)->where('occupant_version',$p->occupant_version)->whereNull('voided_at')->exists()) return null;
        if (!DB::table('evaluation_versions')->where('congress_edition_id',$edition->id)->where('status','published')->exists()) return null;
        return $p;
    }

    public static function revision(object $edition, object $p): string
    {
        return hash('sha256',implode('|',[$edition->id,$p->registration_id,$p->id,$p->occupant_version,RegistrationEmailVerification::normalize($p->email)]));
    }

    public static function matches(object $edition, object $row): ?object
    {
        if ($row->kind !== self::KIND || (int)$row->congress_edition_id !== (int)$edition->id) return null;
        $p = self::candidate($edition,$row->email);
        return $p && (int)$p->id === (int)$row->participant_id && (int)$p->occupant_version === (int)$row->occupant_version
            && hash_equals(self::revision($edition,$p),$row->revision) ? $p : null;
    }

    public static function clear(Request $r): void
    {
        $r->session()->forget([self::SESSION,'evaluation.access_id','evaluation.group_id']);
    }

    public function request(Request $r, string $email): void
    {
        $email = RegistrationEmailVerification::normalize($email);
        $prior = $r->session()->get(self::SESSION);
        self::clear($r);
        $e = app(IndividualAttendance::class)->current();
        $p = $e ? self::candidate($e,$email) : null;
        $revision = $p ? self::revision($e,$p) : hash('sha256',random_bytes(32));
        // Reuse an unverified challenge for resends; changing address never bypasses per-address throttles.
        $ticket = is_array($prior) && ($prior['email']??null)===$email && ($prior['revision']??null)===$revision
            && !RegistrationEmailVerification::proof($prior,$e,self::KIND) ? $prior : [
            'key'=>(string)Str::uuid(),'edition'=>$e?->id,'revision'=>$revision,'email'=>$email,
            'participant_id'=>$p?->id,'occupant_version'=>$p?->occupant_version];
        $r->session()->put(self::SESSION,$ticket);
        // Do not disclose whether a person is registered, has attended or shares an address.
        if (!$p) return;
        try { app(RegistrationEmailVerification::class)->request($ticket,$e,self::KIND,$email); }
        catch (ValidationException) { /* Generic response; request limits and mail eligibility remain enforced. */ }
    }

    public function verify(Request $r, string $code): bool
    {
        $ticket = $r->session()->get(self::SESSION);
        if (!is_array($ticket) || !Str::isUuid($ticket['key']??'')) return false;
        $id = DB::transaction(function() use ($ticket,$code) {
            $e = app(IndividualAttendance::class)->current(true);
            if (!$e || (int)$e->id !== (int)$ticket['edition']) return null;
            $p = self::candidate($e,$ticket['email']);
            if (!$p || !hash_equals(self::revision($e,$p),$ticket['revision'])) return null;
            if (!app(RegistrationEmailVerification::class)->verify($ticket,$e,self::KIND,$code)) return null;
            $proof = RegistrationEmailVerification::proof($ticket,$e,self::KIND);
            if (!$proof || !self::matches($e,$proof)) return null;
            // Keep the existing internal credential FK; it is never exposed as a bearer link.
            $p = DB::table('participants')->where('id',$p->id)->lockForUpdate()->first();
            $q = DB::table('participant_access_credentials')->where('participant_id',$p->id)->where('purpose','evaluation')->whereNull('revoked_at');
            $c = $q->lockForUpdate()->first();
            if ($c && (int)$c->occupant_version===(int)$p->occupant_version && CarbonImmutable::parse($c->expires_at)->gt(now()->addHour())) return (int)$c->id;
            if ($c) $q->update(['revoked_at'=>now(),'revocation_reason'=>'Superseded by verified evaluation access']);
            $token = bin2hex(random_bytes(32));
            return (int)DB::table('participant_access_credentials')->insertGetId(['public_id'=>(string)Str::uuid(),
                'registration_id'=>$p->registration_id,'participant_id'=>$p->id,'occupant_version'=>$p->occupant_version,'purpose'=>'evaluation',
                'token_hash'=>hash('sha256',$token),'token_ciphertext'=>Crypt::encryptString($token),'issued_at'=>now(),'expires_at'=>now()->addDays(7),'issued_by'=>null]);
        });
        if (!$id) return false;
        $r->session()->regenerate();
        $r->session()->put('evaluation.access_id',$id);
        return true;
    }

    /** Recheck the current congress, mailbox proof, occupant, approval and attendance on EVERY private action. */
    public static function eligibility(Request $r, object $edition): ?array
    {
        $id=$r->session()->get('evaluation.access_id');$ticket=$r->session()->get(self::SESSION);
        if (!$id || !is_array($ticket)) return null;
        $proof=RegistrationEmailVerification::proof($ticket,$edition,self::KIND);
        if (!$proof || CarbonImmutable::parse($proof->verified_at)->lte(now()->subHour())) return null;
        $p=self::matches($edition,$proof);if(!$p)return null;
        $c=DB::table('participant_access_credentials')->where('id',$id)->where('participant_id',$p->id)->where('registration_id',$p->registration_id)
            ->where('occupant_version',$p->occupant_version)->where('purpose','evaluation')->whereNull('revoked_at')->where('expires_at','>',now())->first();
        if(!$c)return null;
        $a=DB::table('attendance_records')->where('congress_edition_id',$edition->id)->where('registration_id',$p->registration_id)->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version)->whereNull('voided_at')->first();
        return $a?[$c,$p,$a]:null;
    }
}
