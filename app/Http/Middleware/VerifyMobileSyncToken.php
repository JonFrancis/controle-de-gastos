<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyMobileSyncToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedHash = (string) config('mobile.sync.token_hash');
        $providedToken = $request->bearerToken();

        if ($expectedHash === '' || $providedToken === null || ! hash_equals($expectedHash, hash('sha256', $providedToken))) {
            return response()->json(['error' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
