<?php

namespace App\Http\Middleware;

use App\Services\MobileSnapshotSyncService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class MobileDataSyncMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (config('mobile.server_mode')
            || config('mobile.primary_database')
            || $request->attributes->get('mobile_snapshot_sync_handled', false)
            || $response->getStatusCode() >= 400) {
            return;
        }

        $needsInitialSnapshot = $request->isMethod('GET') && in_array($request->path(), ['', '/'], true);
        $changedData = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);

        if (! $needsInitialSnapshot && ! $changedData) {
            return;
        }

        try {
            app(MobileSnapshotSyncService::class)->sync();
        } catch (\Throwable $exception) {
            Log::warning('A cópia móvel não pôde ser sincronizada.', [
                'path' => $request->path(),
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
