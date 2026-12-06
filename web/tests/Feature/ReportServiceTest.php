<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Device;
use App\Models\Project;
use App\Models\TimeSegment;
use App\Models\User;
use App\Services\ReportService;
use App\Support\DateRange;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $ind1;
    private User $ind2;
    private User $proj;
    private User $acct;
    private User $admin;
    private Client $c1;
    private Client $c2;
    private Project $p1;
    private Project $p2;
    private Project $p3;
    private Project $p4;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 12:00:00');

        $this->ind1 = User::factory()->create(['role' => Role::Individual]);
        $this->ind2 = User::factory()->create(['role' => Role::Individual]);
        $this->proj = User::factory()->create(['role' => Role::Project]);
        $this->acct = User::factory()->create(['role' => Role::Accounting]);
        $this->admin = User::factory()->create(['role' => Role::Admin]);

        $this->c1 = Client::factory()->create(['name' => 'Alpha']);
        $this->c2 = Client::factory()->create(['name' => 'Beta']);
        $this->p1 = Project::factory()->for($this->c1)->create(['name' => 'P1']);
        $this->p2 = Project::factory()->for($this->c1)->create(['name' => 'P2']);
        $this->p3 = Project::factory()->for($this->c2)->create(['name' => 'P3']);
        $this->p4 = Project::factory()->for($this->c2)->create(['name' => 'P4', 'archived_at' => now()]);

        $this->p1->users()->attach([$this->ind1->id, $this->ind2->id, $this->proj->id]);
        $this->p2->users()->attach($this->ind1->id);
        $this->p3->users()->attach($this->ind2->id, ['removed_at' => now()]);
        $this->p3->users()->attach($this->proj->id, ['removed_at' => now()]);

        $this->seg($this->ind1, $this->p1, '2026-12-01 09:00', '2026-12-01 10:00');   // 3600
        $this->seg($this->ind1, $this->p2, '2026-12-01 11:00', '2026-12-01 11:30');   // 1800
        $this->seg($this->ind1, null, '2026-12-01 12:00', '2026-12-01 12:10');        // 600 unassigned
        $this->seg($this->ind2, $this->p1, '2026-12-02 09:00', '2026-12-02 11:00');   // 7200
        $this->seg($this->ind2, $this->p3, '2026-12-02 13:00', '2026-12-02 13:45');   // 2700 (assignment since removed)
        $this->seg($this->ind2, $this->p4, '2026-12-02 14:00', '2026-12-02 14:20');   // 1200 archived project
    }

    private function seg(User $user, ?Project $project, string $start, string $end): void
    {
        $device = Device::factory()->for($user)->create();
        TimeSegment::create([
            'user_id' => $user->id, 'device_id' => $device->id, 'project_id' => $project?->id,
            'started_at' => $start, 'ended_at' => $end, 'uuid' => fake()->uuid(),
        ]);
    }

    private function range(string $tz = 'UTC'): DateRange
    {
        return DateRange::fromKey('custom', '2026-12-01', '2026-12-07', $tz);
    }

    /** @return array<string,int> keyed by project name ('-' for unassigned) */
    private function byProject(User $viewer): array
    {
        $out = [];
        foreach (ReportService::for($viewer)->byProject($this->range()) as $row) {
            $out[$row['project']?->name ?? '-'] = $row['seconds'];
        }

        return $out;
    }

    public function test_individual_sees_only_their_own_time_including_unassigned(): void
    {
        $this->assertSame(['P1' => 3600, 'P2' => 1800, '-' => 600], $this->byProject($this->ind1));
    }

    public function test_individual_keeps_history_on_a_project_they_were_removed_from(): void
    {
        $this->assertSame(['P1' => 7200, 'P3' => 2700, 'P4' => 1200], $this->byProject($this->ind2));
    }

    public function test_project_role_sees_totals_only_for_currently_assigned_projects_and_no_unassigned(): void
    {
        $this->assertSame(['P1' => 10800], $this->byProject($this->proj));
    }

    public function test_accounting_sees_all_projects_including_archived_but_not_unassigned_time(): void
    {
        $this->assertSame(['P1' => 10800, 'P2' => 1800, 'P3' => 2700, 'P4' => 1200], $this->byProject($this->acct));
    }

    public function test_admin_sees_everything_including_unassigned_time(): void
    {
        $this->assertSame(['P1' => 10800, 'P2' => 1800, 'P3' => 2700, 'P4' => 1200, '-' => 600], $this->byProject($this->admin));
    }

    public function test_by_client_groups_projects_under_their_client(): void
    {
        $rows = ReportService::for($this->acct)->byClient($this->range());

        $this->assertSame(['Alpha' => 12600, 'Beta' => 3900], collect($rows)->mapWithKeys(fn ($r) => [$r['client']->name => $r['seconds']])->all());
    }

    public function test_by_person_is_admin_only(): void
    {
        $rows = ReportService::for($this->admin)->byPerson($this->range());
        $this->assertEquals(
            [$this->ind1->name => 6000, $this->ind2->name => 11100],
            collect($rows)->mapWithKeys(fn ($r) => [$r['user']->name => $r['seconds']])->all(),
        );

        foreach ([$this->ind1, $this->proj, $this->acct] as $viewer) {
            try {
                ReportService::for($viewer)->byPerson($this->range());
                $this->fail('byPerson must throw for '.$viewer->role->value);
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_project_role_rows_never_identify_a_person(): void
    {
        foreach ([$this->proj, $this->acct] as $viewer) {
            $rows = ReportService::for($viewer)->rows($this->range());
            $this->assertNotEmpty($rows);
            foreach ($rows as $row) {
                $this->assertNull($row['person'], $viewer->role->value.' rows must not carry a person');
            }
        }
        $this->assertNotNull(ReportService::for($this->admin)->rows($this->range())[0]['person']);
    }

    public function test_by_day_sums_to_the_by_project_total(): void
    {
        $days = ReportService::for($this->admin)->byDay($this->range());

        $this->assertCount(7, $days);
        $this->assertSame('2026-12-01', $days[0]['date']);
        $this->assertSame(6000, $days[0]['seconds']);
        $this->assertSame(11100, $days[1]['seconds']);
        $this->assertSame(17100, array_sum(array_column($days, 'seconds')));
    }

    public function test_segment_crossing_local_midnight_is_split_between_days_and_totals_stay_exact(): void
    {
        $nz = User::factory()->create(['role' => Role::Individual, 'timezone' => 'Pacific/Auckland']);
        // 10:30Z-11:30Z on 1 Dec = 23:30 on 1 Dec -> 00:30 on 2 Dec in Auckland (UTC+13)
        $this->seg($nz, null, '2026-12-01 10:30', '2026-12-01 11:30');
        $range = DateRange::fromKey('custom', '2026-12-01', '2026-12-02', 'Pacific/Auckland');

        $days = ReportService::for($nz)->byDay($range);

        $this->assertSame([1800, 1800], array_column($days, 'seconds'));
        $this->assertSame(['2026-12-01', '2026-12-02'], array_column($days, 'date'));
        $this->assertSame(3600, ReportService::for($nz)->byProject($range)[0]['seconds']);
    }

    public function test_segment_is_clipped_at_the_range_edges(): void
    {
        $range = DateRange::fromKey('custom', '2026-12-01', '2026-12-01', 'UTC');
        $this->seg($this->ind1, $this->p1, '2026-11-30 23:30', '2026-12-01 00:30'); // 30 min inside

        $this->assertEquals(['P1' => 3600 + 1800, '-' => 600, 'P2' => 1800], collect(ReportService::for($this->ind1)->byProject($range))
            ->mapWithKeys(fn ($r) => [$r['project']?->name ?? '-' => $r['seconds']])->all());
    }

    public function test_date_range_keys_use_monday_weeks_in_the_viewers_timezone(): void
    {
        $range = DateRange::fromKey('week', null, null, 'UTC'); // now = Thu 2026-12-03

        $this->assertSame('2026-11-30 00:00:00', $range->start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-07 00:00:00', $range->end->format('Y-m-d H:i:s'));

        $last = DateRange::fromKey('last-week', null, null, 'UTC');
        $this->assertSame('2026-11-23 00:00:00', $last->start->format('Y-m-d H:i:s'));

        $month = DateRange::fromKey('last-month', null, null, 'UTC');
        $this->assertSame(['2026-11-01', '2026-12-01'], [$month->start->format('Y-m-d'), $month->end->format('Y-m-d')]);
    }

    public function test_custom_range_end_date_is_inclusive_and_validated(): void
    {
        $range = DateRange::fromKey('custom', '2026-12-01', '2026-12-03', 'UTC');
        $this->assertSame('2026-12-04', $range->end->format('Y-m-d'));

        foreach ([[null, null], ['2026-12-05', '2026-12-01'], ['nope', '2026-12-01'], ['2020-01-01', '2026-12-01']] as [$from, $to]) {
            try {
                DateRange::fromKey('custom', $from, $to, 'UTC');
                $this->fail('expected InvalidArgumentException');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
