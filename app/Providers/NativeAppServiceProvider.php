<?php

namespace App\Providers;

use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\Window;

class NativeAppServiceProvider implements ProvidesPhpIni
{
    public function boot(): void
    {
        Window::open('main')
            ->url(config('desktop.server_url'))
            ->preventLeaveDomain()
            ->webPreferences([
                'nodeIntegration' => false,
                'contextIsolation' => true,
                'sandbox' => true,
            ]);
    }

    /** @return array<string, string> */
    public function phpIni(): array
    {
        return [
            'display_errors' => '1',
            'max_execution_time' => '0',
        ];
    }
}
