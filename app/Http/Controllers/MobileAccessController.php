<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMobileAccessRequest;
use App\Models\AppSetting;
use App\Models\Participant;
use App\Models\User;
use App\Services\MobileSnapshotSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MobileAccessController extends Controller
{
    public function edit(): Response
    {
        $settings = AppSetting::query()->first();
        $owner = User::query()->where('mobile_role', User::MOBILE_ROLE_OWNER)->first();
        $participant = User::query()->where('mobile_role', User::MOBILE_ROLE_PARTICIPANT)->first();

        return Inertia::render('Settings/MobileAccess', [
            'owner' => $owner === null ? null : [
                'name' => $owner->name,
                'username' => $owner->username,
            ],
            'participantAccount' => $participant === null ? null : [
                'name' => $participant->name,
                'username' => $participant->username,
                'participantId' => $participant->participant_id,
            ],
            'participants' => Participant::query()
                ->where('active', true)
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id', 'name']),
            'suggestedParticipantId' => Participant::query()
                ->whereRaw('LOWER(name) = ?', ['suzy'])
                ->value('id'),
            'mobileSyncUrl' => $settings?->mobile_sync_url ?: config('mobile.sync.url'),
        ]);
    }

    public function update(UpdateMobileAccessRequest $request, MobileSnapshotSyncService $snapshotSync): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data): void {
            $this->saveAccount(
                role: User::MOBILE_ROLE_OWNER,
                name: $data['owner']['name'],
                username: $data['owner']['username'],
                participantId: null,
                password: $data['owner']['password'] ?? null,
            );
            $this->saveAccount(
                role: User::MOBILE_ROLE_PARTICIPANT,
                name: $data['participant']['name'],
                username: $data['participant']['username'],
                participantId: (int) $data['participant']['participant_id'],
                password: $data['participant']['password'] ?? null,
            );
            AppSetting::query()->firstOrFail()->update([
                'mobile_sync_url' => trim((string) ($data['mobile_sync_url'] ?? '')) ?: null,
            ]);
        });

        if (! config('mobile.server_mode')) {
            $request->attributes->set('mobile_snapshot_sync_handled', true);

            try {
                $snapshotSync->sync();
            } catch (Throwable $exception) {
                Log::warning('A cópia móvel não pôde ser sincronizada após atualizar os acessos.', [
                    'path' => $request->path(),
                    'exception' => $exception::class,
                ]);

                return back()->with('warning', 'Os acessos foram salvos no computador, mas não foram atualizados no celular. O celular pode continuar aceitando a senha anterior. Confira a conexão e salve novamente para tentar sincronizar.');
            }
        }

        $message = config('mobile.server_mode')
            ? 'Os acessos do celular foram atualizados no servidor.'
            : 'Os acessos foram salvos e sincronizados com o aplicativo móvel.';

        return back()->with('success', $message);
    }

    private function saveAccount(string $role, string $name, string $username, ?int $participantId, ?string $password): void
    {
        $account = User::query()->firstOrNew(['mobile_role' => $role]);
        $account->name = $name;
        $account->username = $username;
        $account->email = $username.'@mobile.invalid';
        $account->participant_id = $participantId;

        if ($password !== null && $password !== '') {
            $account->password = $password;
        }

        $account->save();
    }
}
