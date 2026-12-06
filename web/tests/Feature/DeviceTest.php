<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Device;
use App\Models\TimeSegment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_device_shows_the_token_once_and_stores_only_a_hash(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/devices', ['name' => "Rich's MacBook"]);

        $response->assertOk()->assertSee('termtime login --server', false);
        $device = $user->devices()->firstOrFail();
        $this->assertSame("Rich's MacBook", $device->name);

        preg_match('/--token ([0-9]+\|[A-Za-z0-9]+)/', $response->getContent(), $m);
        $this->assertNotEmpty($m, 'plain token present in page');
        [, $secret] = explode('|', $m[1], 2);
        $stored = PersonalAccessToken::firstOrFail();
        $this->assertNotSame($secret, $stored->token);
        $this->assertSame(hash('sha256', $secret), $stored->token);

        $this->get('/devices')->assertOk()->assertDontSee($secret);
    }

    public function test_token_authenticates_as_the_device(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->post('/devices', ['name' => 'Mac']);
        preg_match('/--token ([0-9]+\|[A-Za-z0-9]+)/', $response->getContent(), $m);

        $found = PersonalAccessToken::findToken($m[1]);

        $this->assertTrue($found->tokenable->is($user->devices()->first()));
    }

    public function test_device_name_is_required(): void
    {
        $this->actingAs(User::factory()->create())->post('/devices', ['name' => ''])
            ->assertSessionHasErrors('name');
    }

    public function test_user_sees_only_their_own_devices_even_as_admin(): void
    {
        $mine = Device::factory()->for(User::factory()->create(['role' => Role::Admin]))->create(['name' => 'Mine']);
        Device::factory()->create(['name' => 'Theirs-secret-name']);

        $this->actingAs($mine->user)->get('/devices')
            ->assertSee('Mine')->assertDontSee('Theirs-secret-name');
    }

    public function test_another_users_device_cannot_be_deleted(): void
    {
        $other = Device::factory()->create();

        $this->actingAs(User::factory()->create())->delete("/devices/{$other->id}")->assertNotFound();

        $this->assertModelExists($other);
    }

    public function test_deleting_a_device_revokes_its_tokens_and_keeps_segments(): void
    {
        $user = User::factory()->create();
        $device = Device::factory()->for($user)->create();
        $device->createToken('device');
        $segment = TimeSegment::factory()->create(['user_id' => $user->id, 'device_id' => $device->id]);

        $this->actingAs($user)->delete("/devices/{$device->id}")->assertRedirect('/devices');

        $this->assertModelMissing($device);
        $this->assertSame(0, PersonalAccessToken::count());
        $this->assertNull($segment->fresh()->device_id);
    }

    public function test_settings_snapshot_renders_read_only_and_escaped(): void
    {
        $user = User::factory()->create();
        Device::factory()->for($user)->create(['settings' => ['idle_threshold' => 300, 'note' => '<script>x</script>']]);

        $this->actingAs($user)->get('/devices')
            ->assertSee('idle_threshold', false)->assertSee('300')
            ->assertDontSee('<script>x</script>', false);
    }
}
