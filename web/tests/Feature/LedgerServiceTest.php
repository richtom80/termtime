<?php

namespace Tests\Feature;

use App\Enums\EntryKind;
use App\Exceptions\LedgerRejected;
use App\Models\Device;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\TimeSegment;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class LedgerServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Project $project;
    private LedgerService $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-06 12:00:00');
        $this->user = User::factory()->create();
        $this->project = Project::factory()->create();
        $this->project->users()->attach($this->user->id);
        $this->ledger = new LedgerService;
    }

    private function data(array $over = []): array
    {
        return array_merge([
            'uuid' => (string) Str::uuid(), 'kind' => 'manual', 'project_id' => $this->project->id,
            'work_date' => '2026-12-05', 'minutes' => 30, 'note' => 'Client workshop',
        ], $over);
    }

    private function rejected(array $over, string $reason): void
    {
        try {
            $this->ledger->record($this->user, $this->data($over), 'web');
            $this->fail("expected rejection $reason");
        } catch (LedgerRejected $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    private function recorded(int $minutes): void
    {
        $device = Device::factory()->for($this->user)->create();
        TimeSegment::factory()->create([
            'user_id' => $this->user->id, 'device_id' => $device->id, 'project_id' => $this->project->id,
            'started_at' => '2026-12-05 09:00:00', 'ended_at' => Carbon::parse('2026-12-05 09:00:00')->addMinutes($minutes),
        ]);
    }

    public function test_records_a_manual_entry(): void
    {
        $e = $this->ledger->record($this->user, $this->data(), 'web');

        $this->assertSame(EntryKind::Manual, $e->kind);
        $this->assertDatabaseHas('time_entries', ['user_id' => $this->user->id, 'minutes' => 30, 'source' => 'web', 'note' => 'Client workshop']);
    }

    public function test_requires_a_note(): void
    {
        $this->rejected(['note' => ''], 'invalid_note');
        $this->rejected(['note' => '   '], 'invalid_note');
        $this->rejected(['note' => str_repeat('x', 501)], 'invalid_note');
    }

    public function test_manual_must_be_positive(): void
    {
        $this->rejected(['minutes' => -10], 'invalid_minutes');
    }

    public function test_zero_minutes_rejected(): void
    {
        $this->rejected(['minutes' => 0, 'kind' => 'adjustment'], 'invalid_minutes');
    }

    public function test_future_date_rejected(): void
    {
        $this->rejected(['work_date' => '2026-12-08'], 'future');
        $this->rejected(['work_date' => 'not a date'], 'invalid_date');
    }

    public function test_todays_date_on_a_mac_ahead_of_the_account_timezone_is_accepted(): void
    {
        // 12:00 UTC on the 6th is already the 7th in Auckland (UTC+13): a Mac there adds time for "today".
        $e = $this->ledger->record($this->user, $this->data(['work_date' => '2026-12-07']), 'cli');

        $this->assertSame('2026-12-07', $e->work_date->format('Y-m-d'));
    }

    public function test_unassigned_or_unallowed_project_rejected(): void
    {
        $this->rejected(['project_id' => null], 'invalid');
        $this->rejected(['project_id' => Project::factory()->create()->id], 'project_not_allowed');
    }

    public function test_negative_adjustment_beyond_the_day_total_is_rejected(): void
    {
        $this->recorded(20);

        $this->rejected(['kind' => 'adjustment', 'minutes' => -60], 'would_go_negative');
        $e = $this->ledger->record($this->user, $this->data(['kind' => 'adjustment', 'minutes' => -20]), 'web');
        $this->assertSame(-20, $e->minutes);
    }

    public function test_undo_appends_an_exact_negation(): void
    {
        $orig = $this->ledger->record($this->user, $this->data(), 'web');

        $rev = $this->ledger->undo($this->user, $orig->uuid, 'Entered twice', 'web');

        $this->assertSame(EntryKind::Reversal, $rev->kind);
        $this->assertSame(-30, $rev->minutes);
        $this->assertSame($orig->uuid, $rev->reverses_uuid);
        $this->assertSame($orig->project_id, $rev->project_id);
        $this->assertSame('2026-12-05', $rev->work_date->format('Y-m-d'));
        $this->assertSame(2, TimeEntry::count());
    }

    public function test_undo_twice_is_rejected(): void
    {
        $orig = $this->ledger->record($this->user, $this->data(), 'web');
        $this->ledger->undo($this->user, $orig->uuid, 'oops', 'web');

        $this->expectExceptionObject(new LedgerRejected('already_reversed'));
        $this->ledger->undo($this->user, $orig->uuid, 'again', 'web');
    }

    public function test_reversal_cannot_be_reversed(): void
    {
        $orig = $this->ledger->record($this->user, $this->data(), 'web');
        $rev = $this->ledger->undo($this->user, $orig->uuid, 'oops', 'web');

        $this->expectExceptionObject(new LedgerRejected('cannot_reverse_reversal'));
        $this->ledger->undo($this->user, $rev->uuid, 'redo', 'web');
    }

    public function test_undo_that_would_go_negative_is_rejected(): void
    {
        $plus = $this->ledger->record($this->user, $this->data(['minutes' => 30]), 'web');
        $this->ledger->record($this->user, $this->data(['kind' => 'adjustment', 'minutes' => -30]), 'web');

        $this->expectExceptionObject(new LedgerRejected('would_go_negative'));
        $this->ledger->undo($this->user, $plus->uuid, 'remove it', 'web');
    }

    public function test_undo_of_an_unknown_or_someone_elses_entry_is_rejected(): void
    {
        $other = TimeEntry::factory()->create();

        $this->expectExceptionObject(new LedgerRejected('reverses_unknown'));
        $this->ledger->undo($this->user, $other->uuid, 'nope', 'web');
    }

    public function test_undo_works_after_the_project_assignment_was_removed(): void
    {
        $orig = $this->ledger->record($this->user, $this->data(), 'web');
        $this->project->users()->updateExistingPivot($this->user->id, ['removed_at' => now()]);

        $rev = $this->ledger->undo($this->user, $orig->uuid, 'left the project', 'web');

        $this->assertSame(-30, $rev->minutes);
    }

    public function test_same_uuid_twice_is_duplicate_not_double_counted(): void
    {
        $device = Device::factory()->for($this->user)->create();
        $item = $this->data(['uuid' => 'abc']);

        $first = $this->ledger->ingest($device, [$item]);
        $second = $this->ledger->ingest($device, [$item]);

        $this->assertSame('accepted', $first[0]['status']);
        $this->assertSame('duplicate', $second[0]['status']);
        $this->assertSame(1, TimeEntry::count());
    }
}
