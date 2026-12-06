<?php

namespace App\Services;

use App\Jobs\SendCommitteeInvitation;
use App\Models\EmailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CommitteeInvitations
{
    public const HOURS = 48;

    public function readiness(): array
    {
        $url = parse_url((string) config('app.url')) ?: [];
        $host = strtolower($url['host'] ?? '');
        $publicUrl = ($url['scheme'] ?? '') === 'https' && str_contains($host, '.')
            && !filter_var($host, FILTER_VALIDATE_IP) && !preg_match('/\.(?:local|localhost|test|invalid|example|internal)$/', $host)
            && !isset($url['user']) && !isset($url['pass']) && !isset($url['query']) && !isset($url['fragment'])
            && in_array($url['path'] ?? '', ['', '/'], true);
        $checks = [
            'issuance_enabled' => config('mritcong-invitations.enabled') === true,
            'https_application_url' => (bool) $publicUrl,
            'debug_disabled' => config('app.debug') === false,
            'argon2id_hashing' => config('hashing.driver') === 'argon2id' && in_array('argon2id', password_algos(), true),
            'mail_transport_configured' => DeliveryTransport::configured(),
            'database_queue' => config('queue.default') === 'database'
                && (int) config('queue.connections.database.retry_after') > 60,
            'personnel_privacy_published' => app(PersonnelPrivacy::class)->current() !== null,
            'current_edition' => DB::table('congress_editions')->where('status', 'published')->where('is_current', true)->exists() && QaMailPolicy::currentEditionAllowed(),
        ];
        return ['ready' => !in_array(false, $checks, true), 'checks' => $checks];
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['invitation' => $message]);
    }

    private function lockAdmin(?int $id = null): object
    {
        $query = DB::table('users')->where('account_type', 'super_admin')->where('is_active', true)->whereNotNull('email_verified_at');
        if ($id !== null) $query->where('id', $id);
        $admin = $query->lockForUpdate()->first();
        abort_unless($admin, 403);
        return $admin;
    }

    private function lockEdition(int $id): object
    {
        $edition = DB::table('congress_editions')->where('id', $id)->lockForUpdate()->first();
        if (!$edition || $edition->status !== 'published' || !$edition->is_current) {
            $this->reject('Select the authorized, published current congress edition.');
        }
        return $edition;
    }

    private function ensureUnusedEmail(string $email): void
    {
        if (DB::table('users')->whereRaw('lower(email) = ?', [$email])->exists()) {
            $this->reject('An account already uses this email. Existing personnel reassignment is not supported by this invitation workflow.');
        }
    }

    private function audit(object $invitation, int $actor, string $role, string $action, ?string $reason = null): void
    {
        DB::table('audit_logs')->insert([
            'public_id' => (string) Str::uuid(), 'congress_edition_id' => $invitation->congress_edition_id,
            'actor_user_id' => $actor, 'actor_type' => 'personnel', 'actor_role' => $role,
            'module' => 'personnel', 'action' => $action, 'subject_type' => 'committee_invitation',
            'subject_id' => $invitation->public_id, 'result' => 'success', 'reason' => $reason,
            'occurred_at' => now(),
        ]);
    }

    private function createInvitation(int $admin, array $data, ?object $previous = null): int
    {
        if (QaMailPolicy::enforced() && (!QaMailPolicy::current()->allowsRecipient($data['email'])
            || !QaMailPolicy::current()->allowsEdition(DB::table('congress_editions')->where('id', $data['congress_edition_id'])->first()))) {
            $this->reject('Email delivery is restricted to the authorized congress and eligible recipients.');
        }
        $now = now(); $expires = $now->addHours(self::HOURS);
        $token = bin2hex(random_bytes(32)); $publicId = (string) Str::uuid();
        $id = DB::table('committee_invitations')->insertGetId([
            'public_id' => $publicId, 'full_name' => $data['full_name'], 'email' => $data['email'],
            'congress_edition_id' => $data['congress_edition_id'], 'committee_role' => $data['committee_role'],
            'token_hash' => hash('sha256', $token), 'invited_by' => $admin, 'issued_at' => $now,
            'expires_at' => $expires, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $custom=app(SystemCustomization::class);
        $templateId=$custom->templateId('committee_invitation',(int)$data['congress_edition_id']);
        $message = new EmailMessage;
        $message->forceFill([
            'public_id' => (string) Str::uuid(), 'idempotency_key' => hash('sha256', 'committee_invitation:'.$publicId),
            'congress_edition_id' => $data['congress_edition_id'], 'kind' => 'committee_invitation',
            'committee_invitation_id' => $id, 'recipient_type' => 'invitee', 'recipient_email' => $data['email'],
            'recipient_name' => $data['full_name'], 'sender_email' => config('mail.from.address'),
            'email_template_version_id'=>$templateId, 'sender_name' => $custom->senderName('committee_invitation',(int)$data['congress_edition_id'],$templateId), 'payload_ciphertext' => ['token' => $token],
            'status' => 'pending', 'available_at' => $now, 'expires_at' => $expires, 'max_attempts' => 1,
            'requested_by' => $admin, 'resend_of_id' => $previous?->id,
            'resend_reason' => $previous ? $data['reason'] : null,
        ])->save();
        $this->audit((object) ['public_id' => $publicId, 'congress_edition_id' => $data['congress_edition_id']], $admin, 'super_admin', 'personnel.invitation_issued', $data['reason']);
        return (int) $message->id;
    }

    public function issue(int $admin, array $data): void
    {
        if (!$this->readiness()['ready']) $this->reject('Invitation issuance is not ready.');
        $messageId = DB::transaction(function () use ($admin, $data) {
            $this->lockAdmin($admin); $this->lockEdition((int) $data['congress_edition_id']);
            $data['email'] = Str::lower(trim($data['email'])); $this->ensureUnusedEmail($data['email']);
            if (DB::table('committee_invitations')->whereRaw('lower(email) = ?', [$data['email']])->whereNull('accepted_at')->whereNull('revoked_at')->exists()) {
                $this->reject('An outstanding invitation exists. Use revoke or resend, including for expired invitations.');
            }
            return $this->createInvitation($admin, $data);
        });
        $this->dispatch($messageId);
    }

    public function dispatch(int $messageId): void
    {
        // The durable outbox record survives a queue dispatch failure.
        try {
            if (!QaMailPolicy::permitsDispatch($messageId)) return;
            $job = new SendCommitteeInvitation($messageId);
            if (QaMailPolicy::enforced()) $job->onQueue(QaMailPolicy::queueName());
            \Illuminate\Support\Facades\Bus::dispatch($job);
        }
        catch (Throwable) { /* Recover pending records with the explicit outbox command. */ }
    }

    private function revokeLocked(object $invitation, int $admin, string $reason): void
    {
        if ($invitation->accepted_at || $invitation->revoked_at) $this->reject('This invitation is no longer outstanding.');
        DB::table('committee_invitations')->where('id', $invitation->id)->update([
            'revoked_at' => now(), 'revoked_by' => $admin, 'revocation_reason' => $reason, 'updated_at' => now(),
        ]);
        DB::table('email_messages')->where('committee_invitation_id', $invitation->id)->whereIn('status', ['pending', 'retry_wait'])->update([
            'status' => 'cancelled', 'cancelled_at' => now(), 'payload_ciphertext' => null, 'payload_purged_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($invitation, $admin, 'super_admin', 'personnel.invitation_revoked', $reason);
    }

    public function revoke(int $admin, int $id, string $reason): void
    {
        DB::transaction(function () use ($admin, $id, $reason) {
            $this->lockAdmin($admin);
            $invitation = DB::table('committee_invitations')->where('id', $id)->lockForUpdate()->first();
            abort_unless($invitation, 404);
            $this->revokeLocked($invitation, $admin, $reason);
        });
    }

    public function resend(int $admin, int $id, string $reason): void
    {
        if (!$this->readiness()['ready']) $this->reject('Invitation issuance is not ready.');
        $messageId = DB::transaction(function () use ($admin, $id, $reason) {
            $this->lockAdmin($admin);
            $invitation = DB::table('committee_invitations')->where('id', $id)->first(); abort_unless($invitation, 404);
            $this->lockEdition((int) $invitation->congress_edition_id);
            $invitation = DB::table('committee_invitations')->where('id', $id)->lockForUpdate()->first();
            $this->ensureUnusedEmail(Str::lower($invitation->email));
            $previous = DB::table('email_messages')->where('committee_invitation_id', $id)->latest('id')->first();
            $this->revokeLocked($invitation, $admin, $reason);
            return $this->createInvitation($admin, [
                'full_name' => $invitation->full_name, 'email' => Str::lower($invitation->email),
                'congress_edition_id' => $invitation->congress_edition_id, 'committee_role' => $invitation->committee_role,
                'reason' => $reason,
            ], $previous);
        });
        $this->dispatch($messageId);
    }

    // Read-only check before showing password fields. Only a valid secret reveals link status.
    public function activationLinkError(string $publicId, string $token): ?string
    {
        $invitation = DB::table('committee_invitations')->where('public_id', $publicId)->first();
        if (!$invitation || !hash_equals($invitation->token_hash, hash('sha256', $token))) return 'This invitation link is invalid.';
        if ($invitation->accepted_at) return 'This invitation link has already been used. Your account is already activated. Please sign in.';
        if ($invitation->revoked_at) return 'This invitation is no longer valid. Contact the organizer.';
        if (now()->gte(Carbon::parse($invitation->expires_at))) return 'This invitation has expired. Contact the organizer.';
        if (!$this->readiness()['ready'] || !DB::table('congress_editions')->where('id', $invitation->congress_edition_id)->where('status', 'published')->where('is_current', true)->exists()) return 'Account activation is currently unavailable. Contact the organizer.';
        return null;
    }

    public function activate(string $publicId, array $data): void
    {
        if (!$this->readiness()['ready']) $this->reject('Activation is temporarily unavailable.');
        DB::transaction(function () use ($publicId, $data) {
            $this->lockAdmin();
            $invitation = DB::table('committee_invitations')->where('public_id', $publicId)->first();
            if (!$invitation) $this->reject('This invitation is invalid or no longer available.');
            $this->lockEdition((int) $invitation->congress_edition_id);
            $invitation = DB::table('committee_invitations')->where('id', $invitation->id)->lockForUpdate()->first();
            if ($invitation->accepted_at || $invitation->revoked_at || now()->gte(Carbon::parse($invitation->expires_at))
                || !hash_equals($invitation->token_hash, hash('sha256', $data['token']))) {
                $this->reject('This invitation is invalid or no longer available.');
            }
            // Activation sets credentials only. Login records explicit acknowledgment of the current policy.
            if (!app(PersonnelPrivacy::class)->current(true)) {
                $this->reject('The personnel privacy notice is unavailable. Contact the organizer.');
            }
            $this->ensureUnusedEmail(Str::lower($invitation->email));
            // Explicit Argon2id hashing via Laravel's configured driver (see installation prerequisites).
            $hash = Hash::make($data['password']); $now = now();
            if ($now->gte(Carbon::parse($invitation->expires_at))) $this->reject('This invitation has expired.');
            $userId = DB::table('users')->insertGetId([
                'name' => $invitation->full_name, 'email' => Str::lower($invitation->email), 'password' => $hash,
                'account_type' => 'committee', 'is_active' => true, 'email_verified_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('edition_memberships')->insert([
                'user_id' => $userId, 'congress_edition_id' => $invitation->congress_edition_id,
                'committee_role' => $invitation->committee_role, 'is_active' => true, 'assigned_by' => $invitation->invited_by,
                'activated_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('committee_invitations')->where('id', $invitation->id)->update(['accepted_at' => $now, 'accepted_by' => $userId, 'updated_at' => $now]);
            DB::table('email_messages')->where('committee_invitation_id', $invitation->id)->whereIn('status', ['pending','retry_wait'])->update([
                'status' => 'cancelled', 'cancelled_at' => $now, 'payload_ciphertext' => null, 'payload_purged_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit($invitation, $userId, 'committee', 'personnel.invitation_accepted');
        });
    }
}
