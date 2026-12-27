<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\WorkspaceDatabaseManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class MobileServerModeMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('mobile.server_mode')) {
            return $next($request);
        }

        if (! config('mobile.primary_database')) {
            DB::purge(config('database.default'));
        }

        $path = trim($request->path(), '/');
        $isMobilePath = $path === 'mobile' || str_starts_with($path, 'mobile/');

        if ($this->isPublicPath($path)) {
            return $next($request);
        }

        $guard = Auth::guard('web');
        $user = $guard->user();

        if (config('mobile.primary_database') && $user instanceof User && $user->workspace_id !== null) {
            app(WorkspaceDatabaseManager::class)->switchTo((int) $user->workspace_id);
        }

        if ($path === 'mobile/login') {
            if ($guard->user()?->isMobileOwner()) {
                return redirect()->route('dashboard');
            }

            if ($guard->check()) {
                return redirect()->route('mobile.overview');
            }

            return $this->markPrivate($next($request));
        }

        if (config('mobile.primary_database') && $path === 'desktop/login') {
            if ($user instanceof User && $user->canAccessFullWorkspace()) {
                return redirect()->route('dashboard');
            }

            return $this->markPrivate($next($request));
        }

        if (config('mobile.primary_database') && $path !== 'desktop/login' && $path !== '' && ! $isMobilePath) {
            if (! ($user instanceof User && $user->canAccessFullWorkspace())) {
                return redirect()->route('desktop.login');
            }

            if (in_array($path, ['settings/mobile-access', 'settings/independent-accounts'], true)
                && ! $user->isMobileOwner()) {
                abort(403);
            }

            return $this->markPrivate($next($request));
        }

        if ($path === '') {
            if (config('mobile.primary_database') && $user instanceof User && $user->canAccessFullWorkspace()) {
                return $this->markPrivate($next($request));
            }

            return redirect()->route($guard->check() ? 'mobile.overview' : 'mobile.login');
        }

        if (! $guard->check()) {
            return redirect()->route('mobile.login');
        }

        if (! $isMobilePath) {
            return redirect()->route('mobile.overview');
        }

        return $this->markPrivate($next($request));
    }

    private function isPublicPath(string $path): bool
    {
        return $path === 'up'
            || $path === 'api/mobile/snapshot'
            || $path === 'mobile-sw.js'
            || $path === 'manifest.webmanifest'
            || $path === 'apple-touch-icon.png'
            || $path === 'favicon.ico'
            || str_starts_with($path, 'build/')
            || str_starts_with($path, 'icons/');
    }

    private function markPrivate(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
