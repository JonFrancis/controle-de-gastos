<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class MobileSnapshotSyncService
{
    public function sync(): void
    {
        if (config('mobile.server_mode')) {
            return;
        }

        $settings = AppSetting::query()->first();
        $url = trim((string) $settings?->mobile_sync_url)
            ?: trim((string) config('mobile.sync.url'));

        if ($url === '') {
            throw new RuntimeException('O endereço da cópia móvel não está configurado.');
        }

        $connectionName = (string) config('database.default');
        $sourcePath = (string) config("database.connections.{$connectionName}.database");

        if ($connectionName === '' || $sourcePath === '' || $sourcePath === ':memory:') {
            throw new RuntimeException('A sincronização exige um banco SQLite em arquivo.');
        }

        $temporaryPath = storage_path('app/mobile-sync-'.Str::uuid().'.sqlite');
        File::ensureDirectoryExists(dirname($temporaryPath));

        try {
            $pdo = app('db')->connection($connectionName)->getPdo();
            $pdo->exec('VACUUM INTO '.$pdo->quote($temporaryPath));

            $token = $this->syncToken();
            $file = fopen($temporaryPath, 'rb');

            if ($file === false) {
                throw new RuntimeException('Não foi possível ler o snapshot de sincronização.');
            }

            try {
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->timeout(90)
                    ->attach('snapshot', $file, 'mobile-snapshot.sqlite')
                    ->post($url);
            } finally {
                fclose($file);
            }

            if (! $response->successful()) {
                throw new RuntimeException('O servidor recusou a sincronização (HTTP '.$response->status().').');
            }
        } finally {
            File::delete($temporaryPath);
        }
    }

    private function syncToken(): string
    {
        $path = trim((string) config('mobile.sync.token_file')) ?: storage_path('app/mobile-sync-token');
        File::ensureDirectoryExists(dirname($path));

        if (File::exists($path)) {
            $token = trim((string) File::get($path));

            if (strlen($token) >= 64) {
                return $token;
            }
        }

        $token = bin2hex(random_bytes(32));
        $handle = @fopen($path, 'x');

        if ($handle === false) {
            if (File::exists($path)) {
                $existingToken = trim((string) File::get($path));

                if (strlen($existingToken) >= 64) {
                    return $existingToken;
                }
            }

            throw new RuntimeException('Não foi possível criar o token privado da sincronização.');
        }

        try {
            fwrite($handle, $token);
        } finally {
            fclose($handle);
        }

        @chmod($path, 0600);

        return $token;
    }
}
