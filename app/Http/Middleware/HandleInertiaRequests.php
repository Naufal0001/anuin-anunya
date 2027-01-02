<?php

namespace App\Http\Middleware;

use App\SchoolAccess;
use Illuminate\Http\Request;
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
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'canOpenReports' => $request->user() && (SchoolAccess::role($request->user()) === 'admin'
                    || SchoolAccess::scope($request->user())->whereIn('p.action', ['reports', 'history'])->exists()),
                'user' => $request->user()?->only(['id', 'name', 'email', 'email_verified_at']),
                'role' => $request->user()?->role?->code,
                'idleSeconds' => $request->user()?->idleSeconds(),
                'landing' => $request->user() ? route(SchoolAccess::destination($request->user()), absolute: false) : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
