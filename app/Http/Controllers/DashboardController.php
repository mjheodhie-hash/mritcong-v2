<?php

namespace App\Http\Controllers;

use App\Services\WorkspaceContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __invoke(Request $request, WorkspaceContext $context): Response
    {
        $workspace = $context->forUser($request->user());
        abort_unless($workspace, 403);
        $stats = null;
        $recent = [];
        if ($workspace['role'] === 'system_administrator') {
            $stats = [
                'totalCongresses' => DB::table('congress_editions')->count(),
                'pastCongresses' => DB::table('congress_editions')->where('status', 'archived')->count(),
                'activeCongresses' => DB::table('congress_editions')->where('status', 'published')->where('is_current', true)->count(),
                'committeeAccounts' => DB::table('users')->where('account_type', 'committee')->where('is_active', true)->count(),
            ];
            $recent = DB::table('congress_editions')->where('status', 'archived')
                ->orderByRaw('end_date DESC NULLS LAST')->orderByDesc('edition_number')->limit(5)
                ->get(['id', 'title', 'start_date', 'end_date', 'venue'])->map(fn ($edition) => [
                    'id' => (int) $edition->id, 'title' => $edition->title,
                    'start_date' => $edition->start_date, 'end_date' => $edition->end_date, 'venue' => $edition->venue,
                ])->values();
        }
        return Inertia::render('dashboard', ['workspace' => $workspace, 'stats' => $stats, 'recentCongresses' => $recent]);
    }
}
