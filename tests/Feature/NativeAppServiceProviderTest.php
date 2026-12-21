<?php

namespace Tests\Feature;

use App\Providers\NativeAppServiceProvider;
use App\Services\DesktopDataMigrationService;
use Mockery;
use Native\Desktop\Facades\Window;
use Tests\TestCase;

class NativeAppServiceProviderTest extends TestCase
{
    public function test_desktop_opens_the_ubuntu_login_without_migrating_a_local_database(): void
    {
        $this->mock(DesktopDataMigrationService::class)->shouldNotReceive('migrate');

        $window = Mockery::mock();
        $window->shouldReceive('url')->once()
            ->with('https://jonfrancisserver.tail74b2f3.ts.net:10000/desktop/login')->andReturnSelf();
        $window->shouldReceive('preventLeaveDomain')->once()->andReturnSelf();
        $window->shouldReceive('webPreferences')->once()->with([
            'nodeIntegration' => false,
            'contextIsolation' => true,
            'sandbox' => true,
        ])->andReturnSelf();

        Window::shouldReceive('open')->once()->with('main')->andReturn($window);

        (new NativeAppServiceProvider)->boot();
    }
}
