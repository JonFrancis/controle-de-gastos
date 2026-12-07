<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PrimaryDatabaseAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('mobile.server_mode', true);
        config()->set('mobile.primary_database', true);
    }

    public function test_guest_cannot_access_desktop_data(): void
    {
        $this->get('/settings/catalogs')->assertRedirect(route('desktop.login'));
        $this->get('/desktop/login')->assertOk();
    }

    public function test_participant_cannot_access_desktop_data(): void
    {
        $participant = User::factory()->create(['mobile_role' => User::MOBILE_ROLE_PARTICIPANT]);

        $this->actingAs($participant)->get('/settings/catalogs')->assertRedirect(route('desktop.login'));
    }

    public function test_owner_can_access_desktop_data(): void
    {
        $owner = User::factory()->create(['mobile_role' => User::MOBILE_ROLE_OWNER]);

        $this->actingAs($owner)->get('/settings/catalogs')->assertOk();
    }

    public function test_owner_can_update_mobile_access_credentials_in_server_mode(): void
    {
        $owner = User::factory()->create([
            'mobile_role' => User::MOBILE_ROLE_OWNER,
            'username' => 'owner',
        ]);
        $suzy = Participant::create(['name' => 'Suzy']);

        $response = $this->actingAs($owner)
            ->from(route('settings.mobile-access'))
            ->put(route('settings.mobile-access.update'), [
                'owner' => [
                    'name' => 'Titular',
                    'username' => 'owner',
                    'password' => 'new-owner-password',
                    'password_confirmation' => 'new-owner-password',
                ],
                'participant' => [
                    'name' => 'Suzy',
                    'username' => 'suzy',
                    'participant_id' => $suzy->id,
                    'password' => 'new-participant-password',
                    'password_confirmation' => 'new-participant-password',
                ],
                'mobile_sync_url' => 'https://example.test/api/mobile/snapshot',
            ]);

        $response->assertRedirect(route('settings.mobile-access'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $participantAccount = User::query()
            ->where('mobile_role', User::MOBILE_ROLE_PARTICIPANT)
            ->firstOrFail();

        $this->assertSame('suzy', $participantAccount->username);
        $this->assertSame($suzy->id, $participantAccount->participant_id);
        $this->assertTrue(Hash::check('new-participant-password', $participantAccount->password));
    }

    public function test_guest_cannot_update_mobile_access_credentials_in_server_mode(): void
    {
        $this->put(route('settings.mobile-access.update'))
            ->assertRedirectToRoute('desktop.login');
    }

    public function test_participant_cannot_update_mobile_access_credentials_in_server_mode(): void
    {
        $participant = User::factory()->create(['mobile_role' => User::MOBILE_ROLE_PARTICIPANT]);

        $this->actingAs($participant)
            ->put(route('settings.mobile-access.update'))
            ->assertRedirectToRoute('desktop.login');
    }

    public function test_snapshot_upload_is_retired_after_cutover(): void
    {
        $token = str_repeat('a', 64);
        config()->set('mobile.sync.token_hash', hash('sha256', $token));

        $this->withToken($token)->post('/api/mobile/snapshot')->assertGone();
    }
}
