<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Device;
use App\Models\Project;
use App\Models\TimeSegment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-06 12:00:00');
    }

    /** @return array{0: Device, 1: string} */
    private function deviceWithToken(?User $user = null): array
    {
        $device = Device::factory()->for($user ?? User::factory()->create())->create();

        return [$device, $device->createToken('device')->plainTextToken];
    }

    private function seg(string $uuid, string $start, string $end, ?int $project = null): array
    {
        return [
            'uuid' => $uuid, 'project_id' => $project,
            'started_at' => "2026-12-01T{$start}:00Z", 'ended_at' => "2026-12-01T{$end}:00Z",
        ];
    }

    protected function forgetAuth(): void
    {
        // The sanctum guard caches the resolved device between requests inside one test.
        $this->app['auth']->forgetGuards();
    }

    private function upload(string $token, array $segments)
    {
        $this->forgetAuth();

        return $this->withToken($token)->postJson('/api/v1/segments', ['segments' => $segments]);
    }

    /** @return list<string> "device|start-end" sorted for exact comparison */
    private function spans(User $user): array
    {
        return $user->segments()->orderBy('started_at')->get()
            ->map(fn ($s) => $s->device_id.'|'.$s->started_at->format('H:i').'-'.$s->ended_at->format('H:i'))
            ->all();
    }

    public function test_projects_lists_only_assigned_unarchived_projects_with_client(): void
    {
        [$device, $token] = $this->deviceWithToken();
        $client = Client::factory()->create(['name' => 'Acme']);
        $ok = Project::factory()->for($client)->create(['name' => 'Site']);
        $archived = Project::factory()->create(['archived_at' => now()]);
        $removed = Project::factory()->create();
        Project::factory()->create(); // not assigned
        $ok->users()->attach($device->user_id);
        $archived->users()->attach($device->user_id);
        $removed->users()->attach($device->user_id, ['removed_at' => now()]);

        $this->withToken($token)->getJson('/api/v1/projects')
            ->assertOk()
            ->assertExactJson([['id' => $ok->id, 'name' => 'Site', 'client' => ['id' => $client->id, 'name' => 'Acme']]]);
    }

    public function test_requests_without_a_token_are_unauthorized(): void
    {
        $this->getJson('/api/v1/projects')->assertUnauthorized();
        $this->postJson('/api/v1/segments', [])->assertUnauthorized();
        $this->putJson('/api/v1/device/settings', [])->assertUnauthorized();
    }

    public function test_valid_segment_is_accepted_and_stored(): void
    {
        [$device, $token] = $this->deviceWithToken();
        $project = Project::factory()->create();
        $project->users()->attach($device->user_id);

        $this->upload($token, [$this->seg('a1', '10:00', '10:30', $project->id)])
            ->assertOk()->assertJsonPath('results.0', ['uuid' => 'a1', 'status' => 'accepted']);

        $row = TimeSegment::firstOrFail();
        $this->assertSame([$device->user_id, $device->id, $project->id], [$row->user_id, $row->device_id, $row->project_id]);
        $this->assertSame('2026-12-01 10:00:00', $row->started_at->format('Y-m-d H:i:s'));
    }

    public function test_null_project_is_accepted_as_unassigned_time(): void
    {
        [, $token] = $this->deviceWithToken();

        $this->upload($token, [$this->seg('a1', '10:00', '10:30')])->assertJsonPath('results.0.status', 'accepted');
    }

    public function test_duplicate_uuid_is_reported_and_stored_once(): void
    {
        [, $token] = $this->deviceWithToken();
        $this->upload($token, [$this->seg('a1', '10:00', '10:30')]);

        $this->upload($token, [$this->seg('a1', '10:00', '10:30')])
            ->assertJsonPath('results.0.status', 'duplicate');

        $this->assertSame(1, TimeSegment::count());
    }

    public function test_unassigned_archived_or_removed_projects_are_rejected_per_item(): void
    {
        [$device, $token] = $this->deviceWithToken();
        $notMine = Project::factory()->create();
        $archived = Project::factory()->create(['archived_at' => now()]);
        $archived->users()->attach($device->user_id);
        $removed = Project::factory()->create();
        $removed->users()->attach($device->user_id, ['removed_at' => now()]);
        $good = Project::factory()->create();
        $good->users()->attach($device->user_id);

        $r = $this->upload($token, [
            $this->seg('n', '09:00', '09:10', $notMine->id),
            $this->seg('a', '09:20', '09:30', $archived->id),
            $this->seg('r', '09:40', '09:50', $removed->id),
            $this->seg('g', '10:00', '10:10', $good->id),
        ])->assertOk()->json('results');

        $this->assertSame(['rejected', 'rejected', 'rejected', 'accepted'], array_column($r, 'status'));
        $this->assertSame(['project_not_allowed', 'project_not_allowed', 'project_not_allowed'], array_slice(array_column($r, 'reason'), 0, 3));
        $this->assertSame(1, TimeSegment::count());
    }

    public function test_invalid_segments_are_rejected_with_reasons(): void
    {
        [, $token] = $this->deviceWithToken();
        $r = $this->upload($token, [
            $this->seg('e1', '10:30', '10:00'),                                   // end before start
            $this->seg('e2', '10:00', '10:00'),                                   // zero length
            ['uuid' => 'long', 'project_id' => null, 'started_at' => '2026-11-30T09:00:00Z', 'ended_at' => '2026-12-01T09:00:01Z'],
            ['uuid' => 'fut', 'project_id' => null, 'started_at' => '2026-12-06T11:50:00Z', 'ended_at' => '2026-12-06T12:30:00Z'],
            ['uuid' => 'bad', 'project_id' => null, 'started_at' => 'not a time', 'ended_at' => '2026-12-01T10:00:00Z'],
            ['project_id' => null, 'started_at' => '2026-12-01T10:00:00Z', 'ended_at' => '2026-12-01T10:10:00Z'], // no uuid
        ])->assertOk()->json('results');

        $this->assertSame(array_fill(0, 6, 'rejected'), array_column($r, 'status'));
        $this->assertSame(['invalid_range', 'invalid_range', 'too_long', 'future', 'invalid_time', 'invalid'], array_column($r, 'reason'));
        $this->assertSame(0, TimeSegment::count());
    }

    public function test_exactly_24_hours_is_allowed(): void
    {
        [, $token] = $this->deviceWithToken();

        $this->upload($token, [['uuid' => 'x', 'project_id' => null, 'started_at' => '2026-11-30T09:00:00Z', 'ended_at' => '2026-12-01T09:00:00Z']])
            ->assertJsonPath('results.0.status', 'accepted');
    }

    public function test_more_than_500_items_is_a_422(): void
    {
        [, $token] = $this->deviceWithToken();
        $items = array_map(fn ($i) => $this->seg("u{$i}", '10:00', '10:01'), range(1, 501));

        $this->upload($token, $items)->assertUnprocessable();
        $this->assertSame(0, TimeSegment::count());
    }

    public function test_later_start_wins_when_two_devices_overlap(): void
    {
        $user = User::factory()->create();
        [$a, $ta] = $this->deviceWithToken($user);
        [$b, $tb] = $this->deviceWithToken($user);

        $this->upload($ta, [$this->seg('s1', '10:00', '10:30')]);
        $this->upload($tb, [$this->seg('s2', '10:20', '10:50')]);

        $this->assertSame(["{$a->id}|10:00-10:20", "{$b->id}|10:20-10:50"], $this->spans($user));
        $this->assertSame(50 * 60, $user->segments->sum(fn ($s) => $s->ended_at->getTimestamp() - $s->started_at->getTimestamp()));
    }

    public function test_out_of_order_upload_gives_the_same_result(): void
    {
        $user = User::factory()->create();
        [$a, $ta] = $this->deviceWithToken($user);
        [$b, $tb] = $this->deviceWithToken($user);

        $this->upload($tb, [$this->seg('s2', '10:20', '10:50')]);
        $this->upload($ta, [$this->seg('s1', '10:00', '10:30')]);

        $this->assertSame(["{$a->id}|10:00-10:20", "{$b->id}|10:20-10:50"], $this->spans($user));
    }

    public function test_contained_segment_splits_the_earlier_one_and_a_third_device_keeps_wall_clock_exact(): void
    {
        $user = User::factory()->create();
        [$a, $ta] = $this->deviceWithToken($user);
        [$b, $tb] = $this->deviceWithToken($user);
        [$c, $tc] = $this->deviceWithToken($user);

        $this->upload($ta, [$this->seg('s1', '10:00', '11:00')]);
        $this->upload($tb, [$this->seg('s2', '10:20', '10:30')]);
        $this->assertSame(["{$a->id}|10:00-10:20", "{$b->id}|10:20-10:30", "{$a->id}|10:30-11:00"], $this->spans($user));

        // 10:25 starts later than A's original 10:00 start, so C beats A's tail even though the tail now starts 10:30
        $this->upload($tc, [$this->seg('s3', '10:25', '10:50')]);

        $this->assertSame([
            "{$a->id}|10:00-10:20", "{$b->id}|10:20-10:25", "{$c->id}|10:25-10:50", "{$a->id}|10:50-11:00",
        ], $this->spans($user));
        $this->assertSame(3600, $user->segments()->get()->sum(fn ($s) => $s->ended_at->getTimestamp() - $s->started_at->getTimestamp()));
    }

    public function test_earlier_start_segment_is_trimmed_around_a_later_one_it_contains(): void
    {
        $user = User::factory()->create();
        [$a, $ta] = $this->deviceWithToken($user);
        [$b, $tb] = $this->deviceWithToken($user);
        $this->upload($tb, [$this->seg('s2', '10:20', '10:30')]);

        $this->upload($ta, [$this->seg('s1', '10:00', '11:00')]);

        $this->assertSame(["{$a->id}|10:00-10:20", "{$b->id}|10:20-10:30", "{$a->id}|10:30-11:00"], $this->spans($user));
    }

    public function test_equal_starts_are_broken_by_higher_device_id_regardless_of_arrival_order(): void
    {
        foreach ([[0, 1], [1, 0]] as $order) {
            $user = User::factory()->create();
            [$a, $ta] = $this->deviceWithToken($user);
            [$b, $tb] = $this->deviceWithToken($user);
            $uploads = [
                fn () => $this->upload($ta, [$this->seg('s1', '10:00', '10:30')]),
                fn () => $this->upload($tb, [$this->seg('s2', '10:00', '10:20')]),
            ];
            foreach ($order as $i) {
                $uploads[$i]();
            }

            $this->assertSame(["{$b->id}|10:00-10:20", "{$a->id}|10:20-10:30"], $this->spans($user), 'order '.json_encode($order));
        }
    }

    public function test_fully_covered_segment_is_accepted_but_adds_no_time(): void
    {
        $user = User::factory()->create();
        [$a, $ta] = $this->deviceWithToken($user);
        [$b, $tb] = $this->deviceWithToken($user);
        $this->upload($tb, [$this->seg('s2', '10:00', '10:30')]);

        $this->upload($ta, [$this->seg('s1', '10:00', '10:20')])
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.reason', 'fully_overlapped');

        $this->assertSame(["{$b->id}|10:00-10:30"], $this->spans($user));
    }

    public function test_a_devices_newer_upload_replaces_its_own_older_time_for_the_same_span(): void
    {
        $user = User::factory()->create();
        [$a, $ta] = $this->deviceWithToken($user);
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $this->upload($ta, [$this->seg('old', '10:00', '10:30')]); // first uploaded as unassigned

        $this->upload($ta, [$this->seg('new', '10:00', '10:30', $project->id)])
            ->assertJsonPath('results.0.status', 'accepted');

        $this->assertSame(["{$a->id}|10:00-10:30"], $this->spans($user));
        $this->assertSame($project->id, $user->segments()->firstOrFail()->project_id);
    }

    public function test_a_replacement_inside_an_older_segment_splits_it_and_keeps_the_rest(): void
    {
        $user = User::factory()->create();
        [$a, $ta] = $this->deviceWithToken($user);
        $project = Project::factory()->create();
        $project->users()->attach($user->id);
        $this->upload($ta, [$this->seg('old', '10:00', '10:30')]);

        $this->upload($ta, [$this->seg('new', '10:10', '10:20', $project->id)]);

        $rows = $user->segments()->orderBy('started_at')->get();
        $this->assertSame([null, $project->id, null], $rows->pluck('project_id')->all());
        $this->assertSame(["{$a->id}|10:00-10:10", "{$a->id}|10:10-10:20", "{$a->id}|10:20-10:30"], $this->spans($user));
    }

    public function test_replacing_own_time_never_exceeds_wall_clock_time(): void
    {
        $user = User::factory()->create();
        [, $ta] = $this->deviceWithToken($user);
        $this->upload($ta, [$this->seg('s1', '10:00', '10:30')]);
        $this->upload($ta, [$this->seg('s2', '10:20', '10:50')]);

        $this->assertSame(50 * 60, $user->segments()->get()->sum(fn ($s) => $s->ended_at->getTimestamp() - $s->started_at->getTimestamp()));
    }

    public function test_replacing_own_time_does_not_touch_another_devices_segments(): void
    {
        $user = User::factory()->create();
        [$a, $ta] = $this->deviceWithToken($user);
        [$b, $tb] = $this->deviceWithToken($user);
        $this->upload($tb, [$this->seg('b1', '09:00', '09:30')]);
        $this->upload($ta, [$this->seg('a1', '10:00', '10:30')]);

        $this->upload($ta, [$this->seg('a2', '10:00', '10:30')])->assertJsonPath('results.0.status', 'accepted');

        $this->assertSame(["{$b->id}|09:00-09:30", "{$a->id}|10:00-10:30"], $this->spans($user));
    }

    public function test_other_users_segments_never_interact(): void
    {
        [$a, $ta] = $this->deviceWithToken();
        [$b, $tb] = $this->deviceWithToken();
        $this->upload($ta, [$this->seg('s1', '10:00', '10:30')]);
        $this->upload($tb, [$this->seg('s2', '10:20', '10:50')]);

        $this->assertSame(["{$a->id}|10:00-10:30"], $this->spans($a->user));
        $this->assertSame(["{$b->id}|10:20-10:50"], $this->spans($b->user));
    }

    public function test_settings_snapshot_is_stored_and_marks_device_seen(): void
    {
        [$device, $token] = $this->deviceWithToken();

        $this->withToken($token)->putJson('/api/v1/device/settings', ['settings' => ['idle_threshold' => 300, 'rounding' => 'none']])
            ->assertNoContent();

        $device->refresh();
        $this->assertSame(['idle_threshold' => 300, 'rounding' => 'none'], $device->settings);
        $this->assertTrue($device->last_seen_at->equalTo(now()));
    }

    public function test_settings_over_8kb_are_rejected(): void
    {
        [$device, $token] = $this->deviceWithToken();

        $this->withToken($token)->putJson('/api/v1/device/settings', ['settings' => ['blob' => str_repeat('x', 9000)]])
            ->assertUnprocessable();
        $this->assertNull($device->fresh()->settings);
    }

    public function test_deactivated_users_token_stops_working_on_every_route(): void
    {
        [$device, $token] = $this->deviceWithToken();
        $device->user->update(['active' => false]);

        $this->withToken($token)->getJson('/api/v1/projects')->assertUnauthorized();
        $this->upload($token, [$this->seg('s1', '10:00', '10:30')])->assertUnauthorized();
        $this->withToken($token)->putJson('/api/v1/device/settings', ['settings' => ['a' => 1]])->assertUnauthorized();
        $this->assertSame(0, TimeSegment::count());
    }

    public function test_revoked_device_token_gets_401(): void
    {
        [$device, $token] = $this->deviceWithToken();
        $device->tokens()->delete();

        $this->withToken($token)->getJson('/api/v1/projects')->assertUnauthorized();
    }

    public function test_api_is_throttled(): void
    {
        config(['termtime.api_rate_limit' => 3]);
        [, $token] = $this->deviceWithToken();

        foreach (range(1, 3) as $_) {
            $this->withToken($token)->getJson('/api/v1/projects')->assertOk();
        }
        $this->withToken($token)->getJson('/api/v1/projects')->assertStatus(429);
    }
}
