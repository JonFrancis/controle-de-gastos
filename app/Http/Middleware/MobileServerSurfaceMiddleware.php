<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MobileServerSurfaceMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('mobile.server_mode') || config('mobile.primary_database')) {
            return $next($request);
        }

        $path = trim($request->path(), '/');
        $isMobilePage = $path === 'mobile' || str_starts_with($path, 'mobile/');
        $isStaticAsset = str_starts_with($path, 'build/') || str_starts_with($path, 'icons/');
        $isAllowed = $path === ''
            || $path === 'up'
            || $path === 'api/mobile/snapshot'
            || $path === 'mobile-sw.js'
            || $path === 'manifest.webmanifest'
            || $path === 'apple-touch-icon.png'
            || $path === 'favicon.ico'
            || $isMobilePage
            || $isStaticAsset;

        if (! $isAllowed) {
            return response()->json(['message' => 'Not found.'], Response::HTTP_NOT_FOUND);
        }

        return $next($request);
    }
}
