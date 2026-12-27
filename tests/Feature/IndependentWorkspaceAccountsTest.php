<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Services\WorkspaceDatabaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IndependentWorkspaceAccountsTest extends TestCase
{
    use RefreshDatabase;

    private string $workspaceDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('mobile.server_mode', true);
        config()->set('mobile.primary_database', true);
        $this->workspaceDirectory = sys_get_temp_dir().'/gastos-workspaces-'.bin2hex(random_bytes(8));
        config()->set('mobile.workspaces_directory', $this->workspaceDirectory);
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        app(WorkspaceDatabaseManager::class)->switchTo(1);
        File::deleteDirectory($this->workspaceDirectory);

        parent::tearDown();
    }

    public function test_owner_creates_an_account_with_its_own_database_for_desktop_and_mobile_login(): void
    {
        $owner = User::factory()->create([
            'username' => 'owner',
            'mobile_role' => User::MOBILE_ROLE_OWNER,
            'workspace_id' => 1,
        ]);

        $this->actingAs($owner)->get(route('settings.independent-accounts'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/IndependentAccounts', false)
                ->where('accounts', []));

        $this->actingAs($owner)->post(route('settings.independent-accounts.store'), [
            'name' => 'Ana',
            'username' => 'ana-independente',
            'password' => 'independent-secret-123',
            'password_confirmation' => 'independent-secret-123',
        ])->assertRedirectToRoute('settings.independent-accounts');

        $this->assertTrue(config('mobile.primary_database'));
        $account = User::query()->where('username', 'ana-independente')->firstOrFail();
        $this->assertSame(User::MOBILE_ROLE_STANDALONE, $account->mobile_role);
        $this->assertGreaterThan(1, $account->workspace_id);
        $this->assertTrue(Hash::check('independent-secret-123', $account->password));
        $this->assertFileExists($this->workspaceDirectory.'/'.$account->workspace_id.'.sqlite');

        $databases = app(WorkspaceDatabaseManager::class);
        $databases->switchTo((int) $account->workspace_id);
        $this->assertDatabaseHas('participants', ['name' => 'Eu']);
        Category::query()->create(['name' => 'Categoria privada']);

        $databases->switchTo(1);
        $this->assertDatabaseMissing('categories', ['name' => 'Categoria privada']);

        $databases->switchTo((int) $account->workspace_id);
        $this->assertDatabaseHas('categories', ['name' => 'Categoria privada']);
    }

    public function test_independent_account_requires_a_confirmed_password_and_owner_access(): void
    {
        $owner = User::factory()->create([
            'username' => 'owner',
            'mobile_role' => User::MOBILE_ROLE_OWNER,
            'workspace_id' => 1,
        ]);

        $this->actingAs($owner)->from(route('settings.independent-accounts'))
            ->post(route('settings.independent-accounts.store'), [
                'name' => 'Ana',
                'username' => 'ana-independente',
                'password' => 'independent-secret-123',
                'password_confirmation' => 'different-secret-123',
            ])
            ->assertInvalid(['password']);

        $participant = User::factory()->create([
            'username' => 'participant',
            'mobile_role' => User::MOBILE_ROLE_PARTICIPANT,
            'workspace_id' => 1,
        ]);

        $this->actingAs($participant)->get(route('settings.independent-accounts'))
            ->assertRedirectToRoute('desktop.login');

        $this->assertDatabaseCount('workspaces', 1);
    }

    public function test_standalone_account_can_open_full_desktop_pages_but_cannot_manage_accounts(): void
    {
        $account = User::factory()->create([
            'username' => 'ana-independente',
            'mobile_role' => User::MOBILE_ROLE_STANDALONE,
            'workspace_id' => 1,
        ]);

        $this->actingAs($account)->get('/settings/catalogs')->assertOk();
        $this->actingAs($account)->get('/settings/independent-accounts')->assertForbidden();
        $this->actingAs($account)->get('/settings/mobile-access')->assertForbidden();
    }
}
