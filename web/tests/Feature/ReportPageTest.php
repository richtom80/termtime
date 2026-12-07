<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Device;
use App\Models\Project;
use App\Models\TimeSegment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportPageTest extends TestCase
{
    use RefreshDatabase;

    private User $ind;
    private User $other;
    private User $proj;
    private User $acct;
    private User $admin;
    private Project $p1;
    private Project $p2;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 12:00:00');

        foreach (['ind' => Role::Individual, 'other' => Role::Individual, 'proj' => Role::Project, 'acct' => Role::Accounting, 'admin' => Role::Admin] as $prop => $role) {
            $this->$prop = User::factory()->create(['role' => $role, 'name' => ucfirst($prop).' Person']);
        }
        $client = Client::factory()->create(['name' => 'Acme Ltd']);
        $this->p1 = Project::factory()->for($client)->create(['name' => 'Website']);
        $this->p2 = Project::factory()->for($client)->create(['name' => '=HYPERLINK("http://evil","x")']);
        $this->p1->users()->attach([$this->ind->id, $this->other->id, $this->proj->id]);
        $this->p2->users()->attach($this->other->id);

        $this->seg($this->ind, $this->p1, '2026-12-01 09:00', '2026-12-01 10:00');    // 1h
        $this->seg($this->other, $this->p1, '2026-12-01 09:00', '2026-12-01 11:00');  // 2h
        $this->seg($this->other, $this->p2, '2026-12-02 09:00', '2026-12-02 09:30');  // 0.5h
    }

    private function seg(User $user, Project $project, string $start, string $end): void
    {
        $device = Device::factory()->for($user)->create();
        TimeSegment::create(['user_id' => $user->id, 'device_id' => $device->id, 'project_id' => $project->id,
            'started_at' => $start, 'ended_at' => $end, 'uuid' => fake()->uuid()]);
    }

    private function csv(User $viewer, string $query = 'range=week'): array
    {
        $body = $this->actingAs($viewer)->get("/reports.csv?{$query}")->assertOk()->streamedContent();

        return array_map('str_getcsv', array_values(array_filter(explode("\n", $body))));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/reports')->assertRedirect('/login');
        $this->get('/reports.csv')->assertRedirect('/login');
    }

    public function test_dashboard_and_home_lead_to_reports_for_signed_in_users(): void
    {
        $this->actingAs($this->ind)->get('/dashboard')->assertRedirect('/reports');
        $this->actingAs($this->ind)->get('/')->assertRedirect('/reports');
    }

    public function test_individual_sees_only_their_own_time(): void
    {
        $this->actingAs($this->ind)->get('/reports?range=week')
            ->assertOk()->assertSee('Website')->assertSee('1:00')
            ->assertDontSee('2:00')->assertDontSee('Other Person');
    }

    public function test_project_role_sees_project_totals_but_no_people(): void
    {
        $this->actingAs($this->proj)->get('/reports?range=week')
            ->assertOk()->assertSee('Website')->assertSee('3:00')
            ->assertDontSee('Ind Person')->assertDontSee('Other Person');
    }

    public function test_accounting_sees_all_projects_and_clients(): void
    {
        $this->actingAs($this->acct)->get('/reports?range=week&view=clients')
            ->assertOk()->assertSee('Acme Ltd')->assertSee('3:30');
    }

    public function test_people_view_is_admin_only(): void
    {
        foreach ([$this->ind, $this->proj, $this->acct] as $viewer) {
            $this->actingAs($viewer)->get('/reports?range=week&view=people')->assertForbidden();
        }
        $this->actingAs($this->admin)->get('/reports?range=week&view=people')
            ->assertOk()->assertSee('Ind Person')->assertSee('Other Person')->assertSee('2:30');
    }

    public function test_user_query_parameter_never_widens_scope(): void
    {
        $this->actingAs($this->ind)->get('/reports?range=week&user='.$this->other->id.'&user_id='.$this->other->id)
            ->assertOk()->assertSee('1:00')->assertDontSee('2:00');
        $this->assertCount(2, $this->csv($this->proj, 'range=week&user='.$this->other->id.'&person=1'), 'header + 1 row');
    }

    public function test_unknown_view_falls_back_to_projects_and_bad_range_shows_an_error_not_a_crash(): void
    {
        $this->actingAs($this->acct)->get('/reports?range=week&view=bogus')->assertOk()->assertSee('Website');
        $this->actingAs($this->acct)->get('/reports?range=custom&from=nope&to=2026-12-01')
            ->assertOk()->assertSee('Custom ranges need');
    }

    public function test_project_role_csv_has_no_person_column_or_people(): void
    {
        $rows = $this->csv($this->proj);

        $this->assertSame(['date', 'client', 'project', 'hours', 'real_hours', 'adjustment_hours', 'adjusted'], $rows[0]);
        $this->assertSame([['2026-12-01', 'Acme Ltd', 'Website', '3.00', '3.00', '0.00', 'no']], array_slice($rows, 1));
        $this->assertStringNotContainsString('Person', json_encode($rows));
    }

    public function test_admin_csv_includes_person_column(): void
    {
        $rows = $this->csv($this->admin);

        $this->assertSame(['date', 'person', 'client', 'project', 'hours', 'real_hours', 'adjustment_hours', 'adjusted'], $rows[0]);
        $this->assertContains(['2026-12-01', 'Ind Person', 'Acme Ltd', 'Website', '1.00', '1.00', '0.00', 'no'], $rows);
    }

    public function test_csv_neutralises_formula_injection(): void
    {
        $rows = $this->csv($this->acct);

        $cells = array_merge(...array_map(fn ($r) => array_slice($r, 0, 4), $rows));
        foreach ($cells as $cell) {
            $this->assertDoesNotMatchRegularExpression('/^[=+\-@\t\r]/', $cell, "unsafe cell: {$cell}");
        }
        $this->assertContains("'=HYPERLINK(\"http://evil\",\"x\")", array_column($rows, 2));
    }

    public function test_csv_hours_total_matches_the_page_total(): void
    {
        $rows = array_slice($this->csv($this->acct), 1);
        $hours = array_sum(array_column($rows, 3));

        $this->assertEqualsWithDelta(3.5, $hours, 0.001);
        $this->actingAs($this->acct)->get('/reports?range=week')->assertSee('3:30');
    }

    public function test_html_output_is_escaped(): void
    {
        $this->actingAs($this->acct)->get('/reports?range=week')
            ->assertDontSee('=HYPERLINK("http://evil"', false)->assertSee('=HYPERLINK(&quot;http://evil&quot;', false);
    }

    /** @return array{sheet: string, summary: string, styles: string} */
    private function xlsx(User $viewer, string $query = 'range=week'): array
    {
        $res = $this->actingAs($viewer)->get("/reports.xlsx?{$query}")->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $res->headers->get('Content-Type'));
        $file = tempnam(sys_get_temp_dir(), 'xl');
        file_put_contents($file, $res->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file) === true, 'not a zip');
        $out = ['summary' => $zip->getFromName('xl/worksheets/sheet1.xml'), 'sheet' => $zip->getFromName('xl/worksheets/sheet2.xml'), 'styles' => $zip->getFromName('xl/styles.xml')];
        foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels'] as $part) {
            $this->assertNotFalse($zip->getFromName($part), "missing {$part}");
        }
        $zip->close();
        unlink($file);

        return $out;
    }

    public function test_xlsx_export_has_numeric_hours_a_total_and_no_live_formulas_from_names(): void
    {
        $x = $this->xlsx($this->admin);

        $this->assertNotFalse(simplexml_load_string($x['sheet']), 'sheet is well-formed XML');
        $this->assertStringContainsString('<v>2</v>', $x['sheet']);                         // Other's 2h as a number, not text
        $this->assertMatchesRegularExpression('/<f>SUM\(E2:E\d+\)<\/f>/', $x['sheet']);       // total row sums the hours column
        $this->assertStringContainsString('=HYPERLINK(&quot;http://evil&quot;,&quot;x&quot;)', $x['sheet']);   // kept as text
        $this->assertStringNotContainsString('<f>HYPERLINK', $x['sheet']);
    }

    public function test_xlsx_requires_login_and_hides_people_from_project_role(): void
    {
        $this->get('/reports.xlsx')->assertRedirect('/login');
        $this->assertStringNotContainsString('Other Person', $this->xlsx($this->proj)['sheet']);
        $this->assertStringContainsString('Other Person', $this->xlsx($this->admin)['sheet']);
    }

    public function test_xlsx_summary_sheet_totals_each_project_over_the_range(): void
    {
        $x = $this->xlsx($this->admin);

        $this->assertNotFalse(simplexml_load_string($x['summary']));
        $this->assertStringContainsString('Summary', $this->zipPart($this->admin, 'xl/workbook.xml'));
        $this->assertStringContainsString('Daily', $this->zipPart($this->admin, 'xl/workbook.xml'));
        $this->assertStringContainsString('<v>3</v>', $x['summary']);    // Website: 1h + 2h on two people, one line
        $this->assertStringContainsString('<v>0.5</v>', $x['summary']);  // the second project
        $this->assertSame(2, substr_count($x['summary'], 'Acme Ltd'));   // one line per project, not per day or person
        $this->assertMatchesRegularExpression('/<f>SUM\(C2:C3\)<\/f>/', $x['summary']);
    }

    private function zipPart(User $viewer, string $part): string
    {
        $file = tempnam(sys_get_temp_dir(), 'xl');
        file_put_contents($file, $this->actingAs($viewer)->get('/reports.xlsx?range=week')->getContent());
        $zip = new \ZipArchive;
        $zip->open($file);
        $body = $zip->getFromName($part);
        $zip->close();
        unlink($file);

        return $body;
    }
}
