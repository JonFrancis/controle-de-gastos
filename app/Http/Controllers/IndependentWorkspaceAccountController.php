<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreIndependentWorkspaceAccountRequest;
use App\Models\User;
use App\Services\IndependentWorkspaceAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IndependentWorkspaceAccountController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(config('mobile.primary_database') && $request->user()?->isMobileOwner() === true, 403);

        return Inertia::render('Settings/IndependentAccounts', [
            'accounts' => User::query()
                ->where('mobile_role', User::MOBILE_ROLE_STANDALONE)
                ->with('workspace:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'username', 'workspace_id'])
                ->map(fn (User $user): array => [
                    'name' => $user->name,
                    'username' => $user->username,
                    'workspaceName' => $user->workspace?->name,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function store(StoreIndependentWorkspaceAccountRequest $request, IndependentWorkspaceAccountService $accounts): RedirectResponse
    {
        $data = $request->validated();
        $accounts->create($data['name'], $data['username'], $data['password']);

        return to_route('settings.independent-accounts')->with('success', 'Conta independente criada. Ela já pode entrar no computador e no celular com os dados dela.');
    }
}
