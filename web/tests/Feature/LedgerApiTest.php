<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\DailyTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LedgerApiTest extends TestCase
{
    use RefreshDatabase;

    private Device $device;
    private string $token;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-06 12:00:00');
        $user = User::factory()->create();
        $this->device = Device::factory()->for($user)->create();
        $this->token = $this->device->createToken('device')->plainTextToken;
        $this->project = Project::factory()->create();
        $this->project->users()->attach($user->id);
    }

    private function entry(string $uuid, array $over = []): array
    {
        return array_merge([
            'uuid' => $uuid, 'kind' => 'manual', 'project_id' => $this->project->id,
            'work_date' => '2026-12-05', 'minutes' => 30, 'note' => 'Workshop',
            'reverses_uuid' => null, 'created_at' => '2026-12-05T10:00:00Z',
        ], $over);
    }

    private function upload(array $entries)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->token)->postJson('/api/v1/ledger', ['entries' => $entries]);
    }

    public function test_requires_a_valid_device_token(): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/ledger', ['entries' => []])->assertUnauthorized();
    }

    public function test_returns_per_entry_results_and_keeps_good_entries_when_one_is_rejected(): void
    {
        $res = $this->upload([$this->entry('a'), $this->entry('b', ['note' => '']), $this->entry('c', ['minutes' => 15])])->assertOk();

        $this->assertSame(['accepted', 'rejected', 'accepted'], array_column($res->json('results'), 'status'));
        $this->assertSame('invalid_note', $res->json('results.1.reason'));
        $this->assertSame(2, TimeEntry::count());
        $this->assertSame('cli', TimeEntry::first()->source);
    }

    public function test_a_reversal_uploaded_with_its_original_nets_to_zero(): void
    {
        $res = $this->upload([$this->entry('a'), $this->entry('r', ['kind' => 'reversal', 'minutes' => -30, 'reverses_uuid' => 'a', 'note' => 'undo'])])->assertOk();

        $this->assertSame(['accepted', 'accepted'], array_column($res->json('results'), 'status'));
        $this->assertSame(0, (int) TimeEntry::sum('minutes'));
    }

    public function test_over_500_entries_is_a_validation_error(): void
    {
        $many = array_map(fn ($i) => $this->entry("u$i"), range(1, 501));

        $this->upload($many)->assertUnprocessable();
    }

    public function test_resyncing_segments_does_not_change_ledger_rows(): void
    {
        $seg = ['uuid' => 's1', 'project_id' => $this->project->id, 'started_at' => '2026-12-05T09:00:00Z', 'ended_at' => '2026-12-05T09:20:00Z'];
        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->postJson('/api/v1/segments', ['segments' => [$seg]])->assertOk();
        $this->upload([$this->entry('a', ['minutes' => 10])])->assertOk();

        $newer = ['uuid' => 's2'] + $seg; // a resync re-uploads the same span under a fresh uuid
        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->postJson('/api/v1/segments', ['segments' => [$newer]])->assertOk();

        $this->assertSame(1, TimeEntry::count());
        $this->assertSame(10, TimeEntry::first()->minutes);
        $rows = DailyTotals::compute('2026-12-05', '2026-12-05');
        $this->assertSame(1800, $rows[0]['real']); // 20 min recorded + 10 min ledger
    }
}
