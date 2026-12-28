<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('mobile.server_mode', true);
        config()->set('mobile.primary_database', true);
    }

    public function test_mobile_login_includes_the_pwa_manifest_in_the_initial_html(): void
    {
        $this->withoutVite();

        $this->get(route('mobile.login'))
            ->assertOk()
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest?v=20261227" />', false);
    }

    public function test_authenticated_dashboard_includes_the_pwa_manifest_in_the_initial_html(): void
    {
        $this->withoutVite();
        $owner = $this->createUser(User::MOBILE_ROLE_OWNER);

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest?v=20261227" />', false)
            ->assertSee("navigator.serviceWorker.register('/mobile-sw.js'", false);
    }

    public function test_mobile_login_remembers_the_participant_when_checked(): void
    {
        $user = $this->createUser(User::MOBILE_ROLE_PARTICIPANT);

        $response = $this->post(route('mobile.login.store'), [
            'username' => 'login-user',
            'password' => 'correct-password',
            'remember' => true,
        ]);

        $response->assertRedirectToRoute('mobile.overview');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseMissing('users', [
            'id' => $user->id,
            'remember_token' => null,
        ]);
    }

    public function test_desktop_login_remembers_the_owner_when_checked(): void
    {
        $user = $this->createUser(User::MOBILE_ROLE_OWNER);

        $response = $this->post(route('desktop.login.store'), [
            'username' => 'login-user',
            'password' => 'correct-password',
            'remember' => true,
        ]);

        $this->assertAuthenticatedAs($user, 'web');
        $this->get('/')->assertOk();
        $this->assertDatabaseMissing('users', [
            'id' => $user->id,
            'remember_token' => null,
        ]);
    }

    public function test_desktop_login_opens_the_full_app_for_an_independent_account(): void
    {
        $user = $this->createUser(User::MOBILE_ROLE_STANDALONE);

        $this->post(route('desktop.login.store'), [
            'username' => 'login-user',
            'password' => 'correct-password',
            'remember' => false,
        ])->assertRedirectToRoute('dashboard');

        $this->assertAuthenticatedAs($user, 'web');
        $this->get('/')->assertOk();
    }

    public function test_mobile_login_opens_the_mobile_workspace_for_an_independent_account(): void
    {
        $user = $this->createUser(User::MOBILE_ROLE_STANDALONE);

        $this->post(route('mobile.login.store'), [
            'username' => 'login-user',
            'password' => 'correct-password',
            'remember' => false,
        ])->assertRedirectToRoute('mobile.overview');

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_mobile_login_opens_the_full_app_for_the_owner(): void
    {
        $user = $this->createUser(User::MOBILE_ROLE_OWNER);

        $this->post(route('mobile.login.store'), [
            'username' => 'login-user',
            'password' => 'correct-password',
            'remember' => false,
        ])->assertRedirectToRoute('dashboard');

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_authenticated_owner_visiting_mobile_login_opens_the_full_app(): void
    {
        config()->set('mobile.server_mode', false);
        $owner = $this->createUser(User::MOBILE_ROLE_OWNER);

        $this->actingAs($owner)->get(route('mobile.login'))
            ->assertRedirectToRoute('dashboard');
    }

    public function test_server_redirects_authenticated_owner_from_mobile_login_to_the_full_app(): void
    {
        $owner = $this->createUser(User::MOBILE_ROLE_OWNER);

        $this->actingAs($owner)->get(route('mobile.login'))
            ->assertRedirectToRoute('dashboard');
    }

    public function test_owner_can_still_log_out_through_the_mobile_endpoint(): void
    {
        $owner = $this->createUser(User::MOBILE_ROLE_OWNER);

        $this->actingAs($owner)->post(route('mobile.logout'))
            ->assertRedirectToRoute('mobile.login');

        $this->assertGuest('web');
    }

    public function test_login_does_not_remember_the_user_when_unchecked(): void
    {
        $user = $this->createUser(User::MOBILE_ROLE_PARTICIPANT);

        $response = $this->post(route('mobile.login.store'), [
            'username' => 'login-user',
            'password' => 'correct-password',
            'remember' => false,
        ]);

        $response->assertRedirectToRoute('mobile.overview');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'remember_token' => null,
        ]);
    }

    public function test_login_rejects_a_non_boolean_remember_value(): void
    {
        $user = $this->createUser(User::MOBILE_ROLE_PARTICIPANT);

        $response = $this->from(route('mobile.login'))->post(route('mobile.login.store'), [
            'username' => 'login-user',
            'password' => 'correct-password',
            'remember' => 'yes',
        ]);

        $response->assertInvalid(['remember']);
        $this->assertGuest('web');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'remember_token' => null,
        ]);
    }

    private function createUser(string $mobileRole): User
    {
        return User::factory()->create([
            'username' => 'login-user',
            'password' => 'correct-password',
            'mobile_role' => $mobileRole,
            'workspace_id' => 1,
            'remember_token' => null,
        ]);
    }
}
