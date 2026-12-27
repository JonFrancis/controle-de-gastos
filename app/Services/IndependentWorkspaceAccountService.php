<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class IndependentWorkspaceAccountService
{
    public function __construct(private readonly WorkspaceDatabaseManager $databases) {}

    public function create(string $name, string $username, string $password): User
    {
        $workspace = Workspace::query()->create(['name' => $name]);
        $path = $this->databases->pathFor((int) $workspace->id);

        try {
            File::ensureDirectoryExists(dirname($path), 0700, true);
            if (! touch($path)) {
                throw new RuntimeException('Não foi possível criar o banco de dados da conta.');
            }
            chmod($path, 0600);

            $this->databases->migrate((int) $workspace->id);

            return User::query()->create([
                'name' => $name,
                'email' => $username.'@workspace.invalid',
                'username' => $username,
                'password' => $password,
                'mobile_role' => User::MOBILE_ROLE_STANDALONE,
                'workspace_id' => $workspace->id,
            ]);
        } catch (Throwable $exception) {
            $workspace->delete();
            File::delete($path);

            throw $exception;
        }
    }
}
