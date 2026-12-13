<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** The existing participant audience key is retained for foreign-key and history compatibility. */
final class RegistrationPrivacy
{
    public const TITLE = 'Registration Privacy Policy';
    public const ALL_AUDIENCES_TITLE = 'MRITCONG Privacy Notice';

    public function allAudiences(bool $lock = false): ?object
    {
        $query = DB::table('privacy_policies')->whereNull('congress_edition_id')
            ->where('audience', 'participant')->where('title', self::ALL_AUDIENCES_TITLE)
            ->where('status', 'published');
        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function unified(): ?object
    {
        return $this->allAudiences() ?? DB::table('privacy_policies')->whereNull('congress_edition_id')
            ->where('audience', 'participant')->where('title', self::TITLE)
            ->where('status', 'published')->first();
    }

    public function resolve(int $edition, string $legacyAudience): ?object
    {
        // Until explicit publication, existing approved notices continue to apply.
        // After publication no edition-specific legacy notice overrides the unified policy.
        $policy = $this->unified();
        if (!$policy) {
            $q = DB::table('privacy_policies')->where('audience', $legacyAudience)->where('status', 'published');
            $policy = (clone $q)->where('congress_edition_id', $edition)->first()
                ?? $q->whereNull('congress_edition_id')->first();
        }
        return $this->valid($policy) ? $policy : null;
    }

    public function valid(?object $policy): bool
    {
        return $policy && !blank($policy->content)
            && hash_equals($policy->content_hash, hash('sha256', $policy->content));
    }
}
