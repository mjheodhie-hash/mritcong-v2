<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use App\Services\WorkspaceContext;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $public = $request->attributes->get('mritcong.public_host') || $request->is('/', 'register/*', 'track-registration', 'track-registration/*', 'evaluation', 'evaluation/*', 'certificate/*', 'brand/*', 'email-logo/*');
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'workspaceNotice' => fn () => $public ? null : $request->session()->get('workspace_notice'),
            'auth' => [
                'user' => $public ? null : $request->user(),
            ],
            'workspace' => fn () => $public ? null : app(WorkspaceContext::class)->forUser($request->user()),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
