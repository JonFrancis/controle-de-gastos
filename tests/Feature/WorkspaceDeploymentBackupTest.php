<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class WorkspaceDeploymentBackupTest extends TestCase
{
    private string $temporaryDirectory;

    protected function tearDown(): void
    {
        if (isset($this->temporaryDirectory)) {
            File::deleteDirectory($this->temporaryDirectory);
        }

        parent::tearDown();
    }

    public function test_deployment_backup_copies_the_primary_and_each_numeric_workspace_database(): void
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            $this->markTestSkipped('O backup de implantação é executado em um container Linux.');
        }

        $this->temporaryDirectory = sys_get_temp_dir().'/gastos-workspace-deployment-backup-'.bin2hex(random_bytes(8));
        $workspaceDirectory = $this->temporaryDirectory.'/workspaces';
        $backupDirectory = $this->temporaryDirectory.'/backups';
        $sleepDirectory = $this->temporaryDirectory.'/test-bin';

        File::ensureDirectoryExists($workspaceDirectory);
        File::ensureDirectoryExists($sleepDirectory);

        $composeConfiguration = File::get(base_path('docker-compose.mobile.yaml'));
        foreach ([
            'MOBILE_WORKSPACES_DIRECTORY: /var/lib/gastos-mobile/workspaces',
            'MOBILE_ACCOUNT_BACKUP_DIRECTORY: /srv/storage/gastos/backups/accounts',
        ] as $requiredSetting) {
            $this->assertStringContainsString($requiredSetting, $composeConfiguration);
        }

        $this->createDatabase($this->temporaryDirectory.'/mobile.sqlite', 'principal');
        $this->createDatabase($workspaceDirectory.'/2.sqlite', 'workspace-2');
        $this->createDatabase($workspaceDirectory.'/5.sqlite', 'workspace-5');
        File::put($workspaceDirectory.'/not-an-id.sqlite', 'ignored');

        $sleepPath = $sleepDirectory.'/sleep';
        File::put($sleepPath, "#!/bin/sh\nexit 99\n");
        chmod($sleepPath, 0755);

        $process = new Process(
            ['sh', base_path('docker/mobile/backup-primary.sh')],
            base_path(),
            [
                'DB_DATABASE' => $this->temporaryDirectory.'/mobile.sqlite',
                'MOBILE_WORKSPACES_DIRECTORY' => $workspaceDirectory,
                'MOBILE_SYNC_BACKUP_DIR' => $backupDirectory,
                'PATH' => $sleepDirectory.PATH_SEPARATOR.(getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
            ],
            timeout: 5,
        );
        $process->run();

        $this->assertSame(99, $process->getExitCode(), $process->getErrorOutput());

        $primaryBackups = File::glob($backupDirectory.'/primary-*.sqlite');
        $workspaceBackups = File::glob($backupDirectory.'/workspaces/workspace-*.sqlite');

        $this->assertCount(1, $primaryBackups);
        $this->assertCount(2, $workspaceBackups);
        $this->assertSame('principal', $this->readDatabaseValue($primaryBackups[0]));
        $this->assertSame('workspace-2', $this->readDatabaseValue($backupDirectory.'/workspaces/workspace-2-'.substr(basename($primaryBackups[0]), 8, 10).'.sqlite'));
        $this->assertSame('workspace-5', $this->readDatabaseValue($backupDirectory.'/workspaces/workspace-5-'.substr(basename($primaryBackups[0]), 8, 10).'.sqlite'));
        $this->assertSame(0700, fileperms($backupDirectory.'/workspaces') & 0777);

        foreach ([$primaryBackups[0], ...$workspaceBackups] as $backupPath) {
            $this->assertSame(0600, fileperms($backupPath) & 0777);
        }

        $this->assertSame([], File::glob($backupDirectory.'/workspaces/workspace-not-an-id-*.sqlite'));
    }

    private function createDatabase(string $path, string $value): void
    {
        $database = new PDO('sqlite:'.$path);
        $database->exec('CREATE TABLE backup_test (value TEXT NOT NULL)');
        $statement = $database->prepare('INSERT INTO backup_test (value) VALUES (?)');
        $statement->execute([$value]);
        $database = null;
    }

    private function readDatabaseValue(string $path): string
    {
        $database = new PDO('sqlite:'.$path);

        return (string) $database->query('SELECT value FROM backup_test')->fetchColumn();
    }
}
