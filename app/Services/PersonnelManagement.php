<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PersonnelManagement
{
    public const SESSION_GENERATION = 'mritcong.session_generation';
    public const CHALLENGE_GENERATION = 'mritcong.challenge_generation';
    public const ACTIONS = ['deactivate', 'restore', 'revoke-sessions', 'assign', 'revoke-membership'];

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['personnel' => $message]);
    }

    private function snapshot(object $row): array
    {
        return array_intersect_key((array) $row, array_flip(['id', 'user_id', 'congress_edition_id', 'committee_role', 'is_active', 'assigned_by', 'activated_at', 'deactivated_at', 'session_generation', 'account_type']));
    }

    private function audit(int $admin, string $action, string $type, int $id, ?int $edition, ?object $before, object $after, string $reason, string $batch, array $metadata = []): void
    {
        DB::table('audit_logs')->insert([
            'public_id' => (string) Str::uuid(), 'actor_user_id' => $admin,
            'congress_edition_id' => $edition, 'actor_type' => 'personnel', 'actor_role' => 'super_admin',
            'module' => 'personnel', 'action' => $action, 'subject_type' => $type, 'subject_id' => (string) $id,
            'result' => 'success', 'reason' => $reason, 'batch_id' => $batch,
            'before_values' => $before ? json_encode($this->snapshot($before), JSON_THROW_ON_ERROR) : null,
            'after_values' => json_encode($this->snapshot($after), JSON_THROW_ON_ERROR),
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'occurred_at' => now(),
        ]);
    }

    private function revokeMembership(object $membership, int $admin, string $reason, string $batch): void
    {
        $after = (object) [...(array) $membership, 'is_active' => false, 'deactivated_at' => now()];
        DB::table('edition_memberships')->where('id', $membership->id)->update([
            'is_active' => false, 'deactivated_at' => $after->deactivated_at, 'updated_at' => now(),
        ]);
        $this->audit($admin, 'personnel.membership_revoked', 'edition_membership', (int) $membership->id,
            (int) $membership->congress_edition_id, $membership, $after, $reason, $batch);
    }

    /** Atomically transfer the single active administrator role to an existing verified account. */
    public function transferAdministrator(int $adminId, int $targetId, array $data): void
    {
        DB::transaction(function () use ($adminId, $targetId, $data) {
            $admin = DB::table('users')->where('id', $adminId)->where('account_type', 'super_admin')
                ->where('is_active', true)->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($admin, 403);
            if (!Hash::check($data['current_password'], $admin->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            if ($adminId === $targetId) $this->reject('Select a different account.');
            if ((int) $admin->session_generation !== (int) $data['admin_generation']) $this->reject('Your account changed. Sign in again.');
            $target = DB::table('users')->where('id', $targetId)->lockForUpdate()->first();
            if (!$target || !$target->email_verified_at || !in_array($target->account_type, ['super_admin', 'committee'], true)
                || ($target->account_type === 'committee' && !$target->is_active)
                || ($target->account_type === 'super_admin' && $target->is_active)) {
                $this->reject('Select an active, verified committee account or a verified archived administrator.');
            }
            if ((int) $target->session_generation !== (int) $data['generation']) $this->reject('The selected account changed. Reload before trying again.');
            if (!app(PersonnelPrivacy::class)->current()) $this->reject('Publish a valid personnel privacy notice before transferring access.');
            $reason = $data['reason']; $batch = (string) Str::uuid(); $now = now();
            // Remove operational committee assignments without changing archived edition history.
            foreach ([$adminId, $targetId] as $id) {
                $memberships = DB::table('edition_memberships')->where('user_id', $id)->where('is_active', true)
                    ->whereIn('congress_edition_id', DB::table('congress_editions')->where('status', '!=', 'archived')->select('id'))->lockForUpdate()->get();
                foreach ($memberships as $membership) $this->revokeMembership($membership, $adminId, $reason, $batch);
            }
            // The partial unique index enforces at most one active administrator; the transaction
            // makes retirement and activation visible together, or rolls back both on failure.
            foreach ([$admin, $target] as $account) {
                $id = (int) $account->id; $active = $id === $targetId;
                DB::table('users')->where('id', $id)->update([
                    'account_type' => 'super_admin', 'is_active' => $active, 'deactivated_at' => $active ? null : $now,
                    'session_generation' => (int) $account->session_generation + 1, 'remember_token' => Str::random(60), 'updated_at' => $now,
                ]);
                if (config('session.driver') === 'database' && (config('session.connection') ?: config('database.default')) === config('database.default')) {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $id)->delete();
                }
                DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))->whereRaw('lower(email) = ?', [Str::lower($account->email)])->delete();
                DB::table('email_messages')->where('recipient_user_id', $id)->where('kind', 'password_reset')->where('status', 'pending')->update([
                    'status' => 'cancelled', 'cancelled_at' => $now, 'last_error_code' => 'administrator_transfer', 'payload_ciphertext' => null, 'payload_purged_at' => $now, 'updated_at' => $now,
                ]);
                $after = DB::table('users')->where('id', $id)->first();
                $this->audit($adminId, $active ? 'personnel.administrator_activated' : 'personnel.administrator_archived', 'user', $id, null,
                    $account, $after, $reason, $batch, ['previous_administrator_id' => $adminId, 'next_administrator_id' => $targetId]);
            }
        });
    }

    /** Emergency password recovery is a trusted console operation, never a public route. */
    public function recoverAdministratorPassword(int $id, int $generation, string $email, string $password, string $reason): void
    {
        if (!app()->runningInConsole()) $this->reject('Console access is required.');
        if (config('hashing.driver') !== 'argon2id' || !in_array('argon2id', password_algos(), true)) $this->reject('Argon2id hashing is required.');
        \Illuminate\Support\Facades\Validator::make(['password'=>$password,'reason'=>$reason], [
            'password'=>['required','string','max:128',\Illuminate\Validation\Rules\Password::min(12)->mixedCase()->numbers()->symbols()],
            'reason'=>['required','string','min:10','max:500'],
        ])->validate();
        $hash = Hash::make($password);
        if (password_get_info($hash)['algoName'] !== 'argon2id') $this->reject('Unexpected password hashing algorithm.');
        DB::transaction(function () use ($id,$generation,$email,$hash,$reason) {
            $admin = DB::table('users')->where('account_type','super_admin')->where('is_active',true)->lockForUpdate()->sole();
            if ((int)$admin->id !== $id || (int)$admin->session_generation !== $generation || $admin->email !== $email || !$admin->email_verified_at) $this->reject('Active verified administrator changed or does not match.');
            $now = now();
            DB::table('users')->where('id',$id)->update(['password'=>$hash,'session_generation'=>$generation+1,'remember_token'=>Str::random(60),'updated_at'=>$now]);
            if (config('session.driver') === 'database' && (config('session.connection') ?: config('database.default')) === config('database.default')) {
                DB::table(config('session.table','sessions'))->where('user_id',$id)->delete();
            }
            DB::table(config('auth.passwords.users.table','password_reset_tokens'))->whereRaw('lower(email) = ?',[Str::lower($email)])->delete();
            DB::table('email_messages')->where('recipient_user_id',$id)->where('kind','password_reset')->where('status','pending')->update([
                'status'=>'cancelled','cancelled_at'=>$now,'last_error_code'=>'administrator_emergency_recovery','payload_ciphertext'=>null,'payload_purged_at'=>$now,'updated_at'=>$now,
            ]);
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'actor_type'=>'system','module'=>'authentication','action'=>'personnel.administrator_emergency_recovery',
                'subject_type'=>'user','subject_id'=>(string)$id,'result'=>'success','reason'=>$reason,'before_values'=>json_encode(['session_generation'=>$generation]),
                'after_values'=>json_encode(['session_generation'=>$generation+1]),'metadata'=>json_encode(['source'=>'authorized_artisan_console']),'occurred_at'=>$now]);
        });
    }

    public function change(int $adminId, int $userId, string $action, array $data): void
    {
        abort_unless(in_array($action, self::ACTIONS, true), 404);
        DB::transaction(function () use ($adminId, $userId, $action, $data) {
            // All edition and personnel administration uses the same administrator lock.
            $admin = DB::table('users')->where('id', $adminId)->where('account_type', 'super_admin')
                ->where('is_active', true)->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($admin, 403);
            if (!Hash::check($data['current_password'], $admin->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            $user = DB::table('users')->where('id', $userId)->where('account_type', 'committee')->lockForUpdate()->first();
            abort_unless($user, 404); // No operation can modify or deactivate a Super Administrator.
            if ((int) $user->session_generation !== (int) $data['generation']) $this->reject('This personnel record changed. Reload before trying again.');
            $reason = $data['reason']; $batch = (string) Str::uuid(); $now = now();
            $updates = ['session_generation' => (int) $user->session_generation + 1, 'remember_token' => Str::random(60), 'updated_at' => $now];
            if ($action === 'deactivate') {
                if (!$user->is_active) $this->reject('This account is already inactive.');
                $updates += ['is_active' => false, 'deactivated_at' => $now];
                // Archived membership records are historical; authorization never grants access to them.
                $memberships = DB::table('edition_memberships')->where('user_id', $userId)->where('is_active', true)
                    ->whereIn('congress_edition_id', DB::table('congress_editions')->where('status', '!=', 'archived')->select('id'))->lockForUpdate()->get();
                foreach ($memberships as $membership) $this->revokeMembership($membership, $adminId, $reason, $batch);
            } elseif ($action === 'restore') {
                if ($user->is_active) $this->reject('This account is already active.');
                if (!$user->email_verified_at) $this->reject('The personnel email must be verified before access can be restored.');
                $updates += ['is_active' => true, 'deactivated_at' => null];
                // Never restore memberships implicitly. Assignment is a separate authorized operation.
                foreach (DB::table('edition_memberships')->where('user_id', $userId)->where('is_active', true)
                    ->whereIn('congress_edition_id', DB::table('congress_editions')->where('status', '!=', 'archived')->select('id'))->lockForUpdate()->get() as $membership) {
                    $this->revokeMembership($membership, $adminId, $reason, $batch);
                }
            } elseif (in_array($action, ['assign', 'revoke-membership'], true)) {
                $editionId = (int) $data['congress_edition_id'];
                $edition = DB::table('congress_editions')->where('id', $editionId)->lockForUpdate()->first();
                if (!$edition || $edition->status !== 'published' || !$edition->is_current) $this->reject('Select the published current congress edition.');
                $role = $data['committee_role'];
                $memberships = DB::table('edition_memberships')->where('user_id', $userId)->where('congress_edition_id', $editionId)->lockForUpdate()->get();
                $membership = $memberships->firstWhere('committee_role', $role);
                if ($action === 'revoke-membership') {
                    if (!$membership || !$membership->is_active) $this->reject('This assignment is not active.');
                    $this->revokeMembership($membership, $adminId, $reason, $batch);
                } else {
                    if (!$user->is_active || !$user->email_verified_at) $this->reject('Restore the verified personnel account before assigning a committee.');
                    if ($membership && $membership->is_active && $memberships->where('is_active', true)->count() === 1) $this->reject('This committee assignment is already active.');
                    // One role per current edition. A role change explicitly retires the other role.
                    foreach ($memberships as $old) {
                        if ($old->is_active && $old->committee_role !== $role) $this->revokeMembership($old, $adminId, $reason, $batch);
                    }
                    if (!$membership || !$membership->is_active) {
                        $values = ['is_active' => true, 'assigned_by' => $adminId, 'activated_at' => $now, 'deactivated_at' => null, 'updated_at' => $now];
                        if ($membership) {
                            $id = (int) $membership->id;
                            DB::table('edition_memberships')->where('id', $id)->update($values);
                        } else {
                            $id = DB::table('edition_memberships')->insertGetId($values + ['user_id' => $userId, 'congress_edition_id' => $editionId, 'committee_role' => $role, 'created_at' => $now]);
                        }
                        $after = DB::table('edition_memberships')->where('id', $id)->first();
                        $this->audit($adminId, 'personnel.membership_assigned', 'edition_membership', $id, $editionId, $membership, $after, $reason, $batch);
                    }
                }
            }
            // The durable generation also blocks a stale session row rewritten by an in-flight request.
            DB::table('users')->where('id', $userId)->update($updates);
            $sessionCount = 0;
            if (config('session.driver') === 'database' && (config('session.connection') ?: config('database.default')) === config('database.default')) {
                $sessionCount = DB::table(config('session.table', 'sessions'))->where('user_id', $userId)->delete();
            }
            // Old reset tokens must not survive an administrator's security action.
            DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))->whereRaw('lower(email) = ?', [Str::lower($user->email)])->delete();
            $after = DB::table('users')->where('id', $userId)->first();
            $this->audit($adminId, 'personnel.'.str_replace('-', '_', $action), 'user', $userId, null,
                $user, $after, $reason, $batch, ['deleted_session_rows' => $sessionCount]);
        });
    }
}
