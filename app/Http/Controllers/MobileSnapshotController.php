<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class MobileSnapshotController extends Controller
{
    public function store(Request $request): Response
    {
        if (config('mobile.primary_database')) {
            return response()->json(['error' => 'A sincronização por cópia foi desativada.'], Response::HTTP_GONE);
        }

        $file = $request->file('snapshot');

        if ($file === null || ! $file->isValid()) {
            return response()->json(['error' => 'A cópia do banco não foi recebida.'], Response::HTTP_BAD_REQUEST);
        }

        $size = $file->getSize();
        $maximumBytes = (int) config('mobile.sync.maximum_bytes');

        if ($size === false || $size < 1 || $size > $maximumBytes) {
            return response()->json(['error' => 'O tamanho do banco está fora do limite permitido.'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        try {
            $this->validateSnapshot((string) $file->getRealPath());
        } catch (\Throwable $exception) {
            return response()->json(['error' => 'A cópia recebida não é compatível com o aplicativo.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $targetPath = (string) config('mobile.sync.snapshot_path');
        $backupDirectory = (string) config('mobile.sync.backup_directory');
        $incomingPath = dirname($targetPath).DIRECTORY_SEPARATOR.'.'.basename($targetPath).'.incoming-'.Str::uuid();
        File::ensureDirectoryExists(dirname($targetPath));

        try {
            $file->move(dirname($incomingPath), basename($incomingPath));
            @chmod($incomingPath, 0600);
            $this->preserveDailyBackup($targetPath, $backupDirectory);

            if (! rename($incomingPath, $targetPath)) {
                throw new RuntimeException('Não foi possível substituir o banco sincronizado.');
            }

            @chmod($targetPath, 0600);
            DB::purge((string) config('database.default'));
        } catch (\Throwable $exception) {
            File::delete($incomingPath);

            return response()->json(['error' => 'Não foi possível gravar a cópia sincronizada.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'syncedAt' => now()->toIso8601String(),
            'bytes' => $size,
            'sha256' => hash_file('sha256', $targetPath),
        ]);
    }

    private function validateSnapshot(string $path): void
    {
        if (! is_file($path) || ! extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('O arquivo SQLite não está disponível.');
        }

        $pdo = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $check = $pdo->query('PRAGMA quick_check')->fetchColumn();

        if ($check !== 'ok') {
            throw new RuntimeException('A verificação de integridade do banco falhou.');
        }

        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        $requiredTables = ['migrations', 'users', 'participants', 'purchases'];

        if (array_diff($requiredTables, $tables) !== []) {
            throw new RuntimeException('O banco não contém as tabelas necessárias.');
        }

        unset($pdo);
    }

    private function preserveDailyBackup(string $targetPath, string $backupDirectory): void
    {
        if (! is_file($targetPath) || $backupDirectory === '') {
            return;
        }

        File::ensureDirectoryExists($backupDirectory);
        $dailyBackupPath = $backupDirectory.DIRECTORY_SEPARATOR.'mobile-'.now()->format('Y-m-d').'.sqlite';

        if (! is_file($dailyBackupPath) && ! File::copy($targetPath, $dailyBackupPath)) {
            throw new RuntimeException('Não foi possível preservar a cópia diária anterior.');
        }

        @chmod($dailyBackupPath, 0600);

        foreach (File::files($backupDirectory) as $backup) {
            if (preg_match('/^mobile-\d{4}-\d{2}-\d{2}\.sqlite$/', $backup->getFilename()) === 1
                && $backup->getMTime() < now()->subDays(90)->getTimestamp()) {
                File::delete($backup->getPathname());
            }
        }
    }
}
