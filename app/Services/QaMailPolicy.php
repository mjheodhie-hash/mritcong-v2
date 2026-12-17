<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/** Fail-closed hosted delivery policy. QA and official congresses use distinct queues and cutoffs. Never rewrites recipients. */
final class QaMailPolicy
{
    public const QUEUE = 'mritcong-qa-mail';
    public const LIVE_QUEUE = 'mritcong-live-mail';
    public const OPERATIONAL_QUEUE = 'mritcong-mail';

    public function operational(): bool
    {
        return ($this->settings['operational'] ?? false) === true;
    }

    public function live(): bool
    {
        return ($this->settings['live_enabled'] ?? false) === true && ($this->settings['enabled'] ?? false) === false;
    }

    public static function queueName(): string
    {
        $policy = self::current();
        return $policy->operational() ? self::OPERATIONAL_QUEUE : ($policy->live() ? self::LIVE_QUEUE : self::QUEUE);
    }

    private function editionSlug(): mixed
    {
        return $this->settings[$this->live() ? 'live_edition_slug' : 'edition_slug'] ?? '';
    }

    public function __construct(private readonly array $settings) {}

    public static function current(): self
    {
        if (app()->isProduction() || (app()->environment('testing') && filled(config('mail.operational.not_before')))) {
            return new self(['operational' => true, 'not_before' => config('mail.operational.not_before')]);
        }
        return new self(app()->environment('testing') ? (array) config('mail.qa') : []);
    }

    public static function enforced(): bool
    {
        return app()->isProduction() || (app()->environment('testing') && (filled(config('mail.operational.not_before')) || config('mail.qa.enabled') === true || config('mail.qa.live_enabled') === true));
    }

    private function recipients(): array
    {
        $raw = $this->settings['recipients'] ?? '';
        if (!is_string($raw)) return [];
        $list = array_map(static fn ($email) => strtolower(trim($email)), explode(',', $raw));
        if (count($list) > 30 || count($list) !== count(array_unique($list))) return [];
        foreach ($list as $email) {
            if (str_contains($email, '*') || !filter_var($email, FILTER_VALIDATE_EMAIL)) return [];
        }
        return $list;
    }

    private function cutoff(): ?DateTimeImmutable
    {
        $value = $this->settings[$this->live() ? 'live_not_before' : 'not_before'] ?? '';
        if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/D', $value)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d\TH:i:s\Z') === $value ? $date : null;
    }

    public function valid(): bool
    {
        $slug = $this->editionSlug();
        if ($this->operational()) return $this->cutoff() !== null && $this->cutoff()->getTimestamp() <= now()->timestamp;
        if ($this->live()) {
            return is_string($slug) && !str_starts_with($slug, 'qa-')
                && preg_match('/\A[1-9][0-9]*(?:st|nd|rd|th)-mimaropa-regional-it-congress(?:-[a-z0-9]+(?:-[a-z0-9]+)*)?\z/D', $slug) === 1
                && in_array($this->settings['creation_edition_number'] ?? '', ['', null], true) && $this->cutoff() !== null;
        }
        return ($this->settings['enabled'] ?? false) === true && ($this->settings['live_enabled'] ?? false) === false
            && is_string($slug) && preg_match('/\Aqa-[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $slug) === 1
            && $this->recipients() !== [] && $this->cutoff() !== null;
    }

    public function allowsRecipient(string $email): bool
    {
        if ($this->operational() && app()->isProduction() && preg_match('/(?:\.invalid|\.test|\.example|\.localhost|@example\.(?:com|org|net))$/iD', $email)) return false;
        return $this->valid() && (($this->operational() || $this->live())
            ? !str_contains($email, '*') && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            : in_array(strtolower($email), $this->recipients(), true));
    }

    public function allowsEdition(?object $edition): bool
    {
        return $this->valid() && $edition !== null && ($this->operational() ? !str_starts_with((string) $edition->slug, 'qa-') : $edition->slug === $this->editionSlug())
            && $edition->status === 'published' && (bool) $edition->is_current;
    }

    public static function currentEditionAllowed(): bool
    {
        return !self::enforced() || self::current()->allowsEdition(DB::table('congress_editions')->where('status', 'published')->where('is_current', true)->first());
    }

    public function allowsRegistrationVerification(object $edition,string $email,$createdAt): bool
    {
        if (!$createdAt instanceof \DateTimeInterface && (!is_string($createdAt) || trim($createdAt)==='')) return false;
        try { return $this->allowsEdition($edition) && $this->allowsRecipient($email) && ($createdAt instanceof \DateTimeInterface ? DateTimeImmutable::createFromInterface($createdAt) : new DateTimeImmutable((string)$createdAt,new DateTimeZone('UTC'))) >= $this->cutoff(); }
        catch (\Throwable) { return false; }
    }

    public function allowsMessage(object $message, ?object $edition): bool
    {
        if (!$this->allowsEdition($edition) || (int) $message->congress_edition_id !== (int) $edition->id
            || !in_array($message->kind, ['committee_invitation', 'registration_approved', 'certificate_issued', 'password_reset', 'registration_rejected', 'competition_approved', 'competition_rejected', 'email_verification','bulk_member_verification'], true)
            || !$this->allowsRecipient((string) $message->recipient_email)) return false;
        if (in_array($message->kind,['email_verification','bulk_member_verification'],true) && (($message->recipient_type ?? null) !== 'member' || empty($message->participant_id) || empty($message->registration_id) || empty($message->occupant_version))) return false;
        $createdAt = $message->created_at ?? null;
        if (!$createdAt instanceof \DateTimeInterface && (!is_string($createdAt) || trim($createdAt)==='')) return false;
        try {
            $created = $createdAt instanceof \DateTimeInterface ? DateTimeImmutable::createFromInterface($createdAt) : new DateTimeImmutable($createdAt, new DateTimeZone('UTC'));
            return $created >= $this->cutoff();
        } catch (\Throwable) { return false; }
    }

    public static function permitsMessage(object $message, ?object $edition): bool
    {
        return !self::enforced() || self::current()->allowsMessage($message, $edition);
    }

    public static function permitsDispatch(int $id): bool
    {
        if (!self::enforced()) return true;
        $message = DB::table('email_messages')->where('id', $id)->where('status', 'pending')->first();
        if (!$message) return false;
        $edition = DB::table('congress_editions')->where('id', $message->congress_edition_id)->first();
        return self::current()->allowsMessage($message, $edition);
    }
}
