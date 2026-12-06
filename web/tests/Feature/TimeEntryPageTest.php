<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DurationInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

class TimeEntryPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-06 12:00:00');
        $this->user = User::factory()->create();
        $this->project = Project::factory()->create(['name' => 'Website']);
        $this->project->users()->attach($this->user->id);
    }

    private function add(array $over = [])
    {
        return $this->actingAs($this->user)->post('/entries', array_merge([
            'kind' => 'manual', 'project_id' => $this->project->id, 'work_date' => '2026-12-05',
            'duration' => '1h30m', 'note' => 'Client workshop',
        ], $over));
    }

    public function test_duration_input_forms(): void
    {
        $this->assertSame(90, DurationInput::minutes('1h30m'));
        $this->assertSame(45, DurationInput::minutes('45m'));
        $this->assertSame(120, DurationInput::minutes('2h'));
        $this->assertSame(90, DurationInput::minutes('90'));
        $this->assertSame(-60, DurationInput::minutes('-1h'));
        $this->assertSame(30, DurationInput::minutes('+30'));
        foreach (['', 'abc', '0', '1x', '1h 30'] as $bad) {
            try {
                DurationInput::minutes($bad);
                $this->fail("accepted '$bad'");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_guest_is_redirected(): void
    {
        $this->get('/entries')->assertRedirect('/login');
        $this->post('/entries', [])->assertRedirect('/login');
    }

    public function test_user_can_add_time(): void
    {
        $this->add()->assertRedirect('/entries')->assertSessionHas('status');

        $this->assertDatabaseHas('time_entries', ['user_id' => $this->user->id, 'minutes' => 90, 'kind' => 'manual', 'source' => 'web', 'note' => 'Client workshop']);
        $this->actingAs($this->user)->get('/entries')->assertOk()->assertSee('Website')->assertSee('Client workshop')->assertSee('1:30');
    }

    public function test_user_can_adjust_down(): void
    {
        $this->add(['duration' => '1h']);
        $this->add(['kind' => 'adjustment', 'duration' => '-30m', 'note' => 'Left it running']);

        $this->assertSame([60, -30], TimeEntry::orderBy('id')->pluck('minutes')->all());
    }

    public function test_note_is_required(): void
    {
        $this->add(['note' => ''])->assertSessionHasErrors('note');
        $this->assertSame(0, TimeEntry::count());
    }

    public function test_cannot_add_to_a_project_not_assigned(): void
    {
        $this->add(['project_id' => Project::factory()->create()->id])->assertSessionHasErrors('entry');
        $this->assertSame(0, TimeEntry::count());
    }

    public function test_adjustment_below_zero_shows_the_error(): void
    {
        $this->add(['kind' => 'adjustment', 'duration' => '-30m'])->assertSessionHasErrors('entry');
        $this->assertSame(0, TimeEntry::count());
    }

    public function test_bad_duration_is_a_validation_error(): void
    {
        $this->add(['duration' => 'lots'])->assertSessionHasErrors('duration');
    }

    public function test_user_can_undo_and_both_rows_are_listed(): void
    {
        $this->add();
        $orig = TimeEntry::first();

        $this->actingAs($this->user)->post("/entries/{$orig->uuid}/undo", ['note' => 'Entered twice'])->assertRedirect('/entries');

        $this->assertSame([90, -90], TimeEntry::orderBy('id')->pluck('minutes')->all());
        $this->actingAs($this->user)->get('/entries')->assertOk()->assertSee('Entered twice')->assertSee('reversed');
    }

    public function test_undo_needs_a_note(): void
    {
        $this->add();

        $this->actingAs($this->user)->post('/entries/'.TimeEntry::first()->uuid.'/undo', ['note' => ''])->assertSessionHasErrors('note');
        $this->assertSame(1, TimeEntry::count());
    }

    public function test_user_only_sees_and_undoes_their_own_entries(): void
    {
        $theirs = TimeEntry::factory()->create(['note' => 'Someone elses secret note']);

        $this->actingAs($this->user)->get('/entries')->assertOk()->assertDontSee('Someone elses secret note');
        $this->actingAs($this->user)->post("/entries/{$theirs->uuid}/undo", ['note' => 'x'])->assertSessionHasErrors('entry');
        $this->assertSame(1, TimeEntry::count());
    }
}
