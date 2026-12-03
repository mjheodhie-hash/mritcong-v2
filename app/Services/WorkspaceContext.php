<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class WorkspaceContext
{
    public function forUser(?User $user): ?array
    {
        if (! $user || ! $user->hasVerifiedEmail() || ! Gate::forUser($user)->allows('mritcong.workspace')) {
            return null;
        }

        $admin = Gate::forUser($user)->allows('mritcong.admin');
        $edition = DB::table('congress_editions')->where('status', 'published')
            ->where('is_current', true)->first(['id', 'title', 'start_date', 'end_date', 'venue']);
        $role = $admin ? 'system_administrator' : null;
        if (! $admin && $edition) {
            $role = DB::table('edition_memberships')->where('user_id', $user->id)
                ->where('congress_edition_id', $edition->id)->where('is_active', true)
                ->whereIn('committee_role', ['registration_committee', 'competition_committee'])->value('committee_role');
        }
        if (! $role) {
            return null;
        }
        return ['role' => $role, 'currentCongress' => $edition ? [
            'id' => (int) $edition->id, 'title' => $edition->title,
            'start_date' => $edition->start_date, 'end_date' => $edition->end_date, 'venue' => $edition->venue,
        ] : null];
    }
}
