<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Device;
use App\Models\Project;
use App\Models\TimeSegment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    private function segment(array $attrs = []): TimeSegment
    {
        $user = $attrs['user'] ?? User::factory()->create();
        $device = $attrs['device'] ?? Device::factory()->for($user)->create();

        return TimeSegment::create([
            'user_id' => $user->id,
            'device_id' => $device->id,
            'project_id' => null,
            'started_at' => '2026-12-01 10:00:00',
            'ended_at' => '2026-12-01 10:30:00',
            'uuid' => $attrs['uuid'] ?? 'u-1',
        ]);
    }

    public function test_role_cast_round_trips(): void
    {
        $user = User::factory()->create(['role' => Role::Accounting]);

        $this->assertSame(Role::Accounting, $user->fresh()->role);
        $this->assertSame('accounting', $user->fresh()->getRawOriginal('role'));
    }

    public function test_user_defaults_to_active_utc_individual(): void
    {
        $user = User::factory()->create();

        $this->assertTrue($user->fresh()->active);
        $this->assertSame('UTC', $user->fresh()->timezone);
        $this->assertSame(Role::Individual, $user->fresh()->role);
    }

    public function test_device_and_uuid_pair_must_be_unique(): void
    {
        $user = User::factory()->create();
        $device = Device::factory()->for($user)->create();
        $this->segment(['user' => $user, 'device' => $device, 'uuid' => 'dup']);

        $this->expectException(QueryException::class);
        $this->segment(['user' => $user, 'device' => $device, 'uuid' => 'dup']);
    }

    public function test_same_uuid_is_allowed_on_different_devices(): void
    {
        $user = User::factory()->create();
        $a = Device::factory()->for($user)->create();
        $b = Device::factory()->for($user)->create();
        $this->segment(['user' => $user, 'device' => $a, 'uuid' => 'same']);
        $this->segment(['user' => $user, 'device' => $b, 'uuid' => 'same']);

        $this->assertSame(2, TimeSegment::count());
    }

    public function test_user_with_segments_cannot_be_deleted(): void
    {
        $segment = $this->segment();

        $this->expectException(QueryException::class);
        $segment->user->delete();
    }

    public function test_deleting_a_device_keeps_its_segments(): void
    {
        $segment = $this->segment();
        $segment->device->delete();

        $this->assertNull($segment->fresh()->device_id);
        $this->assertSame(1, TimeSegment::count());
    }

    public function test_assignment_pivot_tracks_removal(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->for(Client::factory())->create();
        $project->users()->attach($user->id);

        $this->assertTrue($user->projects()->whereKey($project->id)->exists());
        $this->assertNull($project->users()->first()->pivot->removed_at);
    }
}
