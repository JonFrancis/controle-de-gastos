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

        $response = $this->post(route('desktop.login.store'), [
            'username' => 'login-user',
            'password' => 'correct-password',
            'remember' => false,
        ]);

        $this->assertAuthenticatedAs($user, 'web');
        $this->get('/')->assertOk();
    }

    public function test_mobile_login_opens_the_mobile_workspace_for_an_independent_account(): void
    {
        $user = $this->createUser(User::MOBILE_ROLE_STANDALONE);

        $response = $this->post(route('mobile.login.store'), [
            'username' => 'login-user',
            'password' => 'correct-password',
            'remember' => false,
        ]);

        $response->assertRedirectToRoute('mobile.overview');
        $this->assertAuthenticatedAs($user, 'web');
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
