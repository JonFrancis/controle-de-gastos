<?php

namespace App\Services;

use App\Models\Workspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WorkspaceDatabaseManager
{
    public function pathFor(int $workspaceId): string
    {
        if ($workspaceId < 1) {
            throw new RuntimeException('A conta não está vinculada a um espaço de trabalho.');
        }

        if ($workspaceId === 1) {
            $authConnection = (string) config('mobile.auth_connection', 'sqlite');

            return (string) config("database.connections.{$authConnection}.database");
        }

        return rtrim((string) config('mobile.workspaces_directory'), '\\/')
            .DIRECTORY_SEPARATOR.$workspaceId.'.sqlite';
    }

    public function switchTo(int $workspaceId): void
    {
        $path = $this->pathFor($workspaceId);
        if ($workspaceId !== 1 && ! is_file($path)) {
            throw new RuntimeException('O banco de dados desta conta não está disponível.');
        }

        if ($workspaceId === 1) {
            DB::purge('workspace');
            DB::setDefaultConnection((string) config('mobile.auth_connection', 'sqlite'));

            return;
        }

        $authConnection = (string) config('mobile.auth_connection', 'sqlite');
        $connection = config("database.connections.{$authConnection}");
        $connection['database'] = $path;
        $connection['url'] = null;

        config()->set('database.connections.workspace', $connection);
        DB::purge('workspace');
        DB::setDefaultConnection('workspace');
    }

    public function migrate(int $workspaceId): void
    {
        if ($workspaceId === 1) {
            return;
        }

        $previousDefault = DB::getDefaultConnection();
        $previousWorkspace = config('database.connections.workspace');
        $previousPrimaryDatabase = config('mobile.primary_database');

        try {
            $this->switchTo($workspaceId);
            $exitCode = Artisan::call('migrate', [
                '--database' => 'workspace',
                '--force' => true,
                '--no-interaction' => true,
            ]);

            if ($exitCode !== 0) {
                throw new RuntimeException('Não foi possível atualizar o banco desta conta.');
            }
        } finally {
            config()->set('database.connections.workspace', $previousWorkspace);
            config()->set('mobile.primary_database', $previousPrimaryDatabase);
            DB::purge('workspace');
            DB::setDefaultConnection($previousDefault);
        }
    }

    /** @return list<int> */
    public function workspaceIds(): array
    {
        return Workspace::query()->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }
}
