<?php

namespace Tests\Feature;

use App\Enums\EntryKind;
use App\Models\TimeEntry;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class TimeEntryModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_an_entry_from_the_factory(): void
    {
        $entry = TimeEntry::factory()->create(['minutes' => 45, 'kind' => EntryKind::Manual]);

        $this->assertDatabaseHas('time_entries', ['id' => $entry->id, 'minutes' => 45, 'kind' => 'manual']);
        $this->assertSame(EntryKind::Manual, $entry->fresh()->kind);
    }

    public function test_updating_an_entry_throws(): void
    {
        $entry = TimeEntry::factory()->create();

        $this->expectException(LogicException::class);
        $entry->update(['note' => 'changed']);
    }

    public function test_deleting_an_entry_throws(): void
    {
        $entry = TimeEntry::factory()->create();

        $this->expectException(LogicException::class);
        $entry->delete();
    }

    public function test_a_second_reversal_of_the_same_uuid_violates_the_unique_index(): void
    {
        $original = TimeEntry::factory()->create();
        $make = fn () => TimeEntry::factory()->create([
            'user_id' => $original->user_id,
            'project_id' => $original->project_id,
            'kind' => EntryKind::Reversal,
            'reverses_uuid' => $original->uuid,
        ]);
        $make();

        $this->expectException(QueryException::class);
        $make();
    }
}
