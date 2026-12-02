<?php

namespace App\Policies;

use App\Models\CompetitionRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CompetitionRegistrationPolicy
{
    private function permits(User $user, CompetitionRegistration $record, string $ability): bool
    {
        if (! $record->exists || ! $record->getKey()) {
            return false;
        }

        $editionId = DB::table('competition_registrations')
            ->where('id', $record->getKey())->value('congress_edition_id');

        return $editionId !== null && Gate::forUser($user)->allows($ability, [(int) $editionId]);
    }

    public function view(User $user, CompetitionRegistration $record): bool
    {
        return $this->permits($user, $record, 'mritcong.competition.view');
    }

    public function update(User $user, CompetitionRegistration $record): bool
    {
        return $this->permits($user, $record, 'mritcong.competition.manage');
    }

    public function approve(User $user, CompetitionRegistration $record): bool
    {
        return $this->update($user, $record);
    }

    public function reject(User $user, CompetitionRegistration $record): bool
    {
        return $this->update($user, $record);
    }

    public function delete(User $user, CompetitionRegistration $record): bool
    {
        return false;
    }
}
