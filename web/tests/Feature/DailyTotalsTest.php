<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\TimeSegment;
use App\Models\User;
use App\Services\DailyTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyTotalsTest extends TestCase
{
    use RefreshDatabase;

    private function segment(User $u, ?Project $p, string $from, string $to): void
    {
        $device = Device::factory()->for($u)->create();
        TimeSegment::factory()->create([
            'user_id' => $u->id, 'device_id' => $device->id, 'project_id' => $p?->id,
            'started_at' => $from, 'ended_at' => $to,
        ]);
    }

    private function device(User $u, int $block): void
    {
        Device::factory()->for($u)->create(['settings' => ['round_minutes' => $block], 'last_seen_at' => now()]);
    }

    public function test_segment_crossing_owner_midnight_splits_across_two_days(): void
    {
        $u = User::factory()->create(['timezone' => 'Pacific/Auckland']); // UTC+13 in December
        $p = Project::factory()->create();
        $this->segment($u, $p, '2026-12-05 10:30:00', '2026-12-05 11:30:00'); // 23:30 -> 00:30 local

        $rows = DailyTotals::compute('2026-12-05', '2026-12-06');

        $this->assertSame(['2026-12-05' => 1800, '2026-12-06' => 1800], collect($rows)->pluck('real', 'date')->all());
    }

    public function test_invalid_timezone_falls_back_to_utc(): void
    {
        $u = User::factory()->create(['timezone' => 'Not/AZone']);
        $p = Project::factory()->create();
        $this->segment($u, $p, '2026-12-05 23:30:00', '2026-12-06 00:30:00');

        $rows = DailyTotals::compute('2026-12-05', '2026-12-06');

        $this->assertSame(['2026-12-05' => 1800, '2026-12-06' => 1800], collect($rows)->pluck('real', 'date')->all());
    }

    public function test_ledger_adds_to_the_day_and_flags_adjusted(): void
    {
        $u = User::factory()->create();
        $p = Project::factory()->create();
        $this->segment($u, $p, '2026-12-05 09:00:00', '2026-12-05 09:20:00');
        TimeEntry::factory()->create(['user_id' => $u->id, 'project_id' => $p->id, 'work_date' => '2026-12-05', 'minutes' => 10]);

        $rows = DailyTotals::compute('2026-12-05', '2026-12-05');

        $this->assertCount(1, $rows);
        $this->assertEquals(['recorded' => 1200, 'ledger' => 600, 'real' => 1800, 'adjusted' => true], array_intersect_key($rows[0], array_flip(['recorded', 'ledger', 'real', 'adjusted'])));
    }

    public function test_billable_rounds_per_person_project_day(): void
    {
        $u = User::factory()->create();
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $this->device($u, 30);
        $this->segment($u, $a, '2026-12-05 09:00:00', '2026-12-05 09:02:00');
        $this->segment($u, $b, '2026-12-05 10:00:00', '2026-12-05 10:31:00');

        $rows = collect(DailyTotals::compute('2026-12-05', '2026-12-05'))->keyBy('project_id');

        $this->assertSame(1800, $rows[$a->id]['billable']);
        $this->assertSame(3600, $rows[$b->id]['billable']);
        $this->assertSame(120, $rows[$a->id]['real']);
    }

    public function test_real_zero_after_adjustment_is_omitted(): void
    {
        $u = User::factory()->create();
        $p = Project::factory()->create();
        $this->device($u, 30);
        $this->segment($u, $p, '2026-12-05 09:00:00', '2026-12-05 09:20:00');
        TimeEntry::factory()->create(['user_id' => $u->id, 'project_id' => $p->id, 'work_date' => '2026-12-05', 'minutes' => -20, 'kind' => 'adjustment']);

        $this->assertSame([], DailyTotals::compute('2026-12-05', '2026-12-05'));
    }

    public function test_unassigned_time_is_not_rounded(): void
    {
        $u = User::factory()->create();
        $this->device($u, 30);
        $this->segment($u, null, '2026-12-05 09:00:00', '2026-12-05 09:02:00');

        $rows = DailyTotals::compute('2026-12-05', '2026-12-05');

        $this->assertSame(120, $rows[0]['billable']);
    }

    public function test_scope_closure_limits_both_segments_and_entries(): void
    {
        $u = User::factory()->create();
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $this->segment($u, $a, '2026-12-05 09:00:00', '2026-12-05 09:10:00');
        $this->segment($u, $b, '2026-12-05 10:00:00', '2026-12-05 10:10:00');
        TimeEntry::factory()->create(['user_id' => $u->id, 'project_id' => $a->id, 'work_date' => '2026-12-05', 'minutes' => 5]);
        TimeEntry::factory()->create(['user_id' => $u->id, 'project_id' => $b->id, 'work_date' => '2026-12-05', 'minutes' => 5]);

        $rows = DailyTotals::compute('2026-12-05', '2026-12-05', fn ($q) => $q->where('project_id', $b->id));

        $this->assertCount(1, $rows);
        $this->assertSame($b->id, $rows[0]['project_id']);
        $this->assertSame(900, $rows[0]['real']);
    }
}
