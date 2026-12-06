<?php

namespace App\Services;

use App\Models\CongressEdition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PersonnelAuthorization
{
    private function activeAccountType(User $user): ?string
    {
        if (! $user->exists || ! $user->getKey()) {
            return null;
        }

        $type = DB::table('users')->where('id', $user->getKey())
            ->where('is_active', true)->value('account_type');

        return in_array($type, ['super_admin', 'committee'], true) && $user->account_type?->value === $type ? $type : null;
    }

    public function allows(User $user, string $ability, mixed $edition = null): bool
    {
        $type = $this->activeAccountType($user);
        if ($type === null) {
            return false;
        }

        $admin = $type === 'super_admin';

        if (in_array($ability, ['admin', 'audit.view'], true)) {
            return $admin;
        }

        if ($ability === 'workspace') {
            return $admin || DB::table('edition_memberships as m')
                ->join('congress_editions as e', 'e.id', '=', 'm.congress_edition_id')
                ->where('m.user_id', $user->getKey())
                ->where('m.is_active', true)
                ->whereIn('m.committee_role', ['registration_committee', 'competition_committee'])
                ->where('e.status', 'published')->where('e.is_current', true)->exists();
        }

        if ($edition instanceof CongressEdition) {
            $edition = $edition->exists ? $edition->getKey() : null;
        }
        if ((! is_int($edition) && ! is_string($edition))
            || filter_var($edition, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            return false;
        }
        $record = DB::table('congress_editions')->where('id', $edition)->first();
        if (! $record) {
            return false;
        }

        $current = $record->status === 'published' && (bool) $record->is_current;
        $read = ['registration.view', 'attendance.view', 'evaluation.view',
            'certificate.view', 'registration.reports', 'competition.view', 'competition.reports'];

        if ($admin) {
            return in_array($ability, $read, true)
                || ($ability === 'edition.configure' && $record->status !== 'archived')
                || ($ability === 'finance.reconcile' && $current);
        }

        if (! $current) {
            return false;
        }

        $role = match ($ability) {
            'registration.view', 'registration.manage', 'attendance.view', 'attendance.manage',
            'evaluation.view', 'evaluation.support', 'certificate.view', 'certificate.support',
            'registration.reports' => 'registration_committee',
            'competition.view', 'competition.manage', 'competition.eligibility',
            'competition.reports' => 'competition_committee',
            default => null,
        };

        return $role !== null && DB::table('edition_memberships')
            ->where('user_id', $user->getKey())
            ->where('congress_edition_id', $record->id)
            ->where('committee_role', $role)->where('is_active', true)->exists();
    }
}
