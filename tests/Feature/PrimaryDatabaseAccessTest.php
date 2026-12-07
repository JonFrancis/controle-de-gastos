<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_snapshot_upload_is_retired_after_cutover(): void
    {
        $token = str_repeat('a', 64);
        config()->set('mobile.sync.token_hash', hash('sha256', $token));

        $this->withToken($token)->post('/api/mobile/snapshot')->assertGone();
    }
}
