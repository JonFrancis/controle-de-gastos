<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\MobileSnapshotStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class MobileAuthenticationController extends Controller
{
    public function create(MobileSnapshotStatus $snapshotStatus): Response|RedirectResponse
    {
        $user = Auth::user();

        if ($user instanceof User && $user->isMobileOwner()) {
            return to_route('dashboard');
        }

        return Inertia::render('Mobile/Login', [
            'accountsConfigured' => User::query()->whereNotNull('username')->exists(),
            'hasSnapshot' => $snapshotStatus->hasSnapshot(),
            'desktopMode' => request()->routeIs('desktop.login'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $credentials = [
            'username' => Str::lower(trim($validated['username'])),
            'password' => $validated['password'],
        ];

        if (! Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['username' => 'Login ou senha incorretos.'])->onlyInput('username');
        }

        $request->session()->regenerate();

        $user = Auth::user();
        $destination = $user instanceof User
            && ($user->isMobileOwner() || ($request->routeIs('desktop.login.store') && $user->canAccessFullWorkspace()))
            ? 'dashboard'
            : 'mobile.overview';

        return redirect()->intended(route($destination));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('mobile.login');
    }
}
