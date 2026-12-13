<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class PersonnelPrivacy
{
    public const TICKET = 'mritcong.personnel_privacy';

    public function current(bool $lock = false): ?stdClass
    {
        $query = DB::table('privacy_policies')
            ->whereNull('congress_edition_id')
            ->where('audience', 'personnel')
            ->where('status', 'published');

        $policy = app(RegistrationPrivacy::class)->allAudiences($lock)
            ?? ($lock ? $query->lockForUpdate() : $query)->first();

        if (! $policy || blank($policy->content) || ! hash_equals($policy->content_hash, hash('sha256', $policy->content))) {
            return null;
        }

        return $policy;
    }

    public function ticket(stdClass $policy): array
    {
        return ['id' => (int) $policy->id, 'hash' => $policy->content_hash, 'at' => now()->timestamp];
    }

    public function matches(mixed $ticket, ?stdClass $policy): bool
    {
        return $policy !== null && is_array($ticket)
            && ($ticket['id'] ?? null) === (int) $policy->id
            && is_string($ticket['hash'] ?? null)
            && hash_equals($policy->content_hash, $ticket['hash'])
            && is_int($ticket['at'] ?? null)
            && $ticket['at'] <= now()->timestamp
            && $ticket['at'] >= now()->timestamp - 1800;
    }

    public function acknowledged(int $userId, stdClass $policy): bool
    {
        return DB::table('privacy_acknowledgments')
            ->where('user_id', $userId)
            ->whereNull('congress_edition_id')
            ->where('privacy_policy_id', $policy->id)
            ->where('policy_content_hash', $policy->content_hash)
            ->whereIn('context', ['personnel_login', 'personnel_invitation'])
            ->exists();
    }

    public function record(int $userId, array $ticket): bool
    {
        return DB::transaction(function () use ($userId, $ticket) {
            $policy = $this->current(true);
            if (! $this->matches($ticket, $policy)) {
                return false;
            }

            $user = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            if (! $user || ! $user->is_active) {
                return false;
            }

            if ($this->acknowledged($userId, $policy)) {
                return true;
            }

            $id = (string) Str::uuid();
            DB::table('privacy_acknowledgments')->insert([
                'public_id' => $id,
                'privacy_policy_id' => $policy->id,
                'user_id' => $userId,
                'congress_edition_id' => null,
                'context' => 'personnel_login',
                'method' => 'online',
                'policy_content_hash' => $policy->content_hash,
                'acknowledged_at' => now()->setTimestamp($ticket['at']),
                'created_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'public_id' => (string) Str::uuid(),
                'actor_user_id' => $userId,
                'actor_type' => 'personnel',
                'actor_role' => $user->account_type,
                'module' => 'privacy',
                'action' => 'personnel.privacy_acknowledged',
                'subject_type' => 'privacy_acknowledgment',
                'subject_id' => $id,
                'result' => 'success',
                'metadata' => json_encode(['policy_id' => $policy->id, 'version' => $policy->version], JSON_THROW_ON_ERROR),
                'occurred_at' => now(),
            ]);

            return true;
        });
    }
}
