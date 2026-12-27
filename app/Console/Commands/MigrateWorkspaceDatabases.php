<?php

namespace App\Console\Commands;

use App\Services\WorkspaceDatabaseManager;
use Illuminate\Console\Command;
use Throwable;

class MigrateWorkspaceDatabases extends Command
{
    protected $signature = 'workspaces:migrate';

    protected $description = 'Aplica as migrações aos bancos de dados dos espaços de trabalho';

    public function handle(WorkspaceDatabaseManager $databases): int
    {
        if (! config('mobile.primary_database')) {
            $this->components->error('Este comando exige o banco de dados principal do servidor.');

            return self::FAILURE;
        }

        foreach ($databases->workspaceIds() as $workspaceId) {
            try {
                $databases->migrate($workspaceId);
                $this->components->info("Espaço {$workspaceId} atualizado.");
            } catch (Throwable $exception) {
                report($exception);
                $this->components->error("Falha ao atualizar o espaço {$workspaceId}.");

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
