<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\ApplicationLifecycleService;
use App\Services\DesktopMigrationNoticeService;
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
            'mobileRole' => function () use ($request): ?string {
                $user = $request->user();

                if (! $request->routeIs('mobile.*') || ! $user instanceof User) {
                    return null;
                }

                return $user->mobile_role;
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            'lifecycle' => fn () => [
                ...app(ApplicationLifecycleService::class)->status(),
                'local' => in_array($request->ip(), ['127.0.0.1', '::1'], true)
                    && in_array($request->getHost(), ['127.0.0.1', 'localhost', '[::1]'], true),
            ],
            'desktopMigrationNotice' => fn () => app(DesktopMigrationNoticeService::class)->current(),
        ];
    }
}
