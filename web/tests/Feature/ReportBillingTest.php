<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Device;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\TimeSegment;
use App\Models\User;
use App\Services\ReportService;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportBillingTest extends TestCase
{
    use RefreshDatabase;

    private User $ind;
    private User $proj;
    private User $acct;
    private User $admin;
    private Project $p1;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 12:00:00');
        $this->ind = User::factory()->create(['role' => Role::Individual]);
        $this->proj = User::factory()->create(['role' => Role::Project]);
        $this->acct = User::factory()->create(['role' => Role::Accounting]);
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->p1 = Project::factory()->for(Client::factory()->create(['name' => 'Acme']))->create(['name' => 'Website']);
        $this->p1->users()->attach([$this->ind->id, $this->proj->id]);

        $device = Device::factory()->for($this->ind)->create(['settings' => ['round_minutes' => 30], 'last_seen_at' => now()]);
        TimeSegment::create(['user_id' => $this->ind->id, 'device_id' => $device->id, 'project_id' => $this->p1->id,
            'started_at' => '2026-12-01 09:00', 'ended_at' => '2026-12-01 09:02', 'uuid' => 'x']);
    }

    private function range(): DateRange
    {
        return DateRange::fromKey('custom', '2026-12-01', '2026-12-01', 'UTC');
    }

    private function entry(array $over = []): void
    {
        TimeEntry::factory()->create(array_merge(['user_id' => $this->ind->id, 'project_id' => $this->p1->id, 'work_date' => '2026-12-01', 'minutes' => 10], $over));
    }

    public function test_project_report_shows_billable_and_real(): void
    {
        $row = ReportService::for($this->ind)->byProject($this->range())[0];

        $this->assertSame(1800, $row['seconds']);
        $this->assertSame(120, $row['real_seconds']);
        $this->assertSame(0, $row['ledger_seconds']);
        $this->assertFalse($row['adjusted']);
    }

    public function test_adjusted_flag_and_ledger_seconds_set_when_ledger_present(): void
    {
        $this->entry();

        $row = ReportService::for($this->ind)->byProject($this->range())[0];

        $this->assertSame(720, $row['real_seconds']);
        $this->assertSame(600, $row['ledger_seconds']);
        $this->assertTrue($row['adjusted']);
        $this->assertSame(1800, $row['seconds']);
    }

    public function test_every_role_sees_the_same_billable_number_for_the_same_row(): void
    {
        $this->entry();
        $seen = [];
        foreach ([$this->ind, $this->proj, $this->acct, $this->admin] as $viewer) {
            $seen[] = ReportService::for($viewer)->byProject($this->range())[0]['seconds'];
        }

        $this->assertSame([1800, 1800, 1800, 1800], $seen);
    }

    public function test_by_client_by_day_and_by_person_use_billable(): void
    {
        $this->entry();
        $r = ReportService::for($this->admin);

        $this->assertSame(1800, $r->byClient($this->range())[0]['seconds']);
        $this->assertSame(1800, $r->byDay($this->range())[0]['seconds']);
        $this->assertSame(1800, $r->byPerson($this->range())[0]['seconds']);
        $this->assertSame(1800, $r->rows($this->range())[0]['seconds']);
        $this->assertTrue($r->rows($this->range())[0]['adjusted']);
    }

    public function test_project_role_cannot_see_entries_on_unassigned_projects_or_unassigned_time(): void
    {
        $other = Project::factory()->create();
        $other->users()->attach($this->ind->id);
        $this->entry(['project_id' => $other->id, 'minutes' => 45]);

        $rows = ReportService::for($this->proj)->byProject($this->range());

        $this->assertSame([$this->p1->id], array_map(fn ($r) => $r['project']->id, $rows));
    }

    public function test_csv_has_billable_real_and_adjusted_columns(): void
    {
        $this->entry();

        $body = $this->actingAs($this->ind)->get('/reports.csv?range=custom&from=2026-12-01&to=2026-12-01')->assertOk()->streamedContent();
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", $body))));

        $this->assertSame(['date', 'client', 'project', 'hours', 'real_hours', 'adjustment_hours', 'adjusted'], $lines[0]);
        $this->assertSame(['2026-12-01', 'Acme', 'Website', '0.50', '0.20', '0.17', 'yes'], $lines[1]);
    }

    public function test_report_page_shows_the_adjusted_marker(): void
    {
        $this->entry();

        $this->actingAs($this->ind)->get('/reports?range=custom&from=2026-12-01&to=2026-12-01')
            ->assertOk()->assertSee('adjusted');
    }

    public function test_report_page_draws_a_daily_chart_and_a_share_chart(): void
    {
        $this->entry();

        $html = $this->actingAs($this->ind)->get('/reports?range=custom&from=2026-12-01&to=2026-12-03')
            ->assertOk()->assertSee('Time by day')->assertSee('Share of billable time')->getContent();

        $this->assertSame(3, substr_count($html, 'data-day='));          // one column per day, empty days included
        $this->assertStringContainsString('Website', $html);             // the share legend names the project
        $this->assertStringContainsString('2026-12-01: 0:30 billable', $html);
    }

    public function test_charts_handle_a_range_with_no_time(): void
    {
        $this->actingAs($this->ind)->get('/reports?range=custom&from=2026-11-01&to=2026-11-02')
            ->assertOk()->assertSee('Time by day')->assertSee('No time to chart');
    }
}
