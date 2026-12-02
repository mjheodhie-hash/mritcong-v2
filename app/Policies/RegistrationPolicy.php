<?php

namespace App\Policies;

use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RegistrationPolicy
{
    private function permits(User $user, Registration $record, string $ability): bool
    {
        if (! $record->exists || ! $record->getKey()) {
            return false;
        }

        $editionId = DB::table('registrations')
            ->where('id', $record->getKey())->value('congress_edition_id');

        return $editionId !== null && Gate::forUser($user)->allows($ability, [(int) $editionId]);
    }

    public function view(User $user, Registration $record): bool
    {
        return $this->permits($user, $record, 'mritcong.registration.view');
    }

    public function update(User $user, Registration $record): bool
    {
        return $this->permits($user, $record, 'mritcong.registration.manage');
    }

    public function approve(User $user, Registration $record): bool
    {
        return $this->update($user, $record);
    }

    public function reject(User $user, Registration $record): bool
    {
        return $this->update($user, $record);
    }

    public function delete(User $user, Registration $record): bool
    {
        return false;
    }
}
