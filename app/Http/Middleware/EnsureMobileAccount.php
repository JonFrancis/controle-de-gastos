<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileAccount
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User || ! in_array($user->mobile_role, [User::MOBILE_ROLE_OWNER, User::MOBILE_ROLE_PARTICIPANT, User::MOBILE_ROLE_STANDALONE], true)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('mobile.login');
        }

        if ($user->mobile_role === User::MOBILE_ROLE_PARTICIPANT && ($user->participant_id === null || ! $user->participant()->where('active', true)->exists())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('mobile.login')->withErrors(['username' => 'Este acesso está sem uma pessoa ativa vinculada.']);
        }

        if ($user->isMobileOwner() && ! $request->routeIs('mobile.logout')) {
            return to_route('dashboard');
        }

        return $next($request);
    }
}
