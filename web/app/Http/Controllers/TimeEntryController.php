<?php

namespace App\Http\Controllers;

use App\Enums\EntryKind;
use App\Exceptions\LedgerRejected;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Services\LedgerService;
use App\Support\DurationInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;

class TimeEntryController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $entries = TimeEntry::with('project')->where('user_id', $user->id)->orderByDesc('id')->get();
        $reversed = $entries->pluck('reverses_uuid')->filter()->flip();
        $tz = in_array($user->timezone, \DateTimeZone::listIdentifiers(), true) ? $user->timezone : 'UTC';

        return view('entries.index', [
            'entries' => $entries,
            'reversed' => $reversed,
            'projects' => Project::whereNull('archived_at')
                ->whereHas('users', fn ($q) => $q->where('users.id', $user->id)->whereNull('project_user.removed_at'))
                ->orderBy('name')->get(),
            'today' => CarbonImmutable::now($tz)->format('Y-m-d'),
        ]);
    }

    public function store(Request $request, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:manual,adjustment'],
            'project_id' => ['required', 'integer'],
            'work_date' => ['required', 'date_format:Y-m-d'],
            'duration' => ['required', 'string', 'max:20'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        try {
            $minutes = DurationInput::minutes($data['duration']);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['duration' => $e->getMessage()]);
        }

        try {
            $ledger->record($request->user(), [
                'uuid' => (string) Str::uuid(), 'kind' => $data['kind'], 'project_id' => (int) $data['project_id'],
                'work_date' => $data['work_date'], 'minutes' => $minutes, 'note' => $data['note'],
            ], 'web');
        } catch (LedgerRejected $e) {
            return back()->withInput()->withErrors(['entry' => $e->describe()]);
        }

        return redirect()->route('entries.index')->with('status', $data['kind'] === EntryKind::Manual->value ? 'Time added.' : 'Adjustment saved.');
    }

    public function undo(Request $request, string $uuid, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        try {
            $ledger->undo($request->user(), $uuid, $data['note'], 'web');
        } catch (LedgerRejected $e) {
            return back()->withErrors(['entry' => $e->describe()]);
        }

        return redirect()->route('entries.index')->with('status', 'Entry undone. Both rows stay in the history.');
    }
}
