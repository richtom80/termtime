<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Support\DateRange;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;

/**
 * The only place reports read time (time_segments and time_entries, via DailyTotals). Every query is
 * scoped to what the viewer's role may see:
 *  individual: their own time (history is theirs even after an assignment is removed)
 *  project:    all people's time on projects they are currently assigned to; never unassigned time or people
 *  accounting: all projects and clients; never unassigned time or people
 *  admin:      everything
 *
 * Every row's `seconds` is BILLABLE time (rounded up per person, project and day); `real_seconds` is
 * recorded + manual time, `ledger_seconds` the manual time and adjustments inside it, and `adjusted`
 * says a human change is part of the row. Days are each person's own local days.
 */
class ReportService
{
    private function __construct(private readonly User $viewer) {}

    public static function for(User $viewer): self
    {
        return new self($viewer);
    }

    /** @return list<array{project: ?Project, client: ?Client, seconds: int, real_seconds: int, ledger_seconds: int, adjusted: bool}> */
    public function byProject(DateRange $range): array
    {
        $groups = $this->group($this->cells($range), fn ($c) => (string) $c['project_id']);
        $projects = Project::with('client')->whereIn('id', array_filter(array_column($groups, 'project_id')))->get()->keyBy('id');

        return collect($groups)->map(fn ($g) => [
            'project' => $projects[$g['project_id']] ?? null,
            'client' => ($projects[$g['project_id']] ?? null)?->client,
        ] + $this->figures($g))
            ->sortBy(fn ($r) => [$r['project'] === null ? 1 : 0, $r['client']?->name ?? '', $r['project']?->name ?? ''])
            ->values()->all();
    }

    /** @return list<array{client: ?Client, seconds: int, real_seconds: int, ledger_seconds: int, adjusted: bool}> */
    public function byClient(DateRange $range): array
    {
        $cells = $this->cells($range);
        $clientOf = Project::whereIn('id', array_filter(array_column($cells, 'project_id')))->pluck('client_id', 'id');
        $cells = array_map(fn ($c) => $c + ['client_id' => $clientOf[$c['project_id']] ?? null], $cells);

        $groups = $this->group($cells, fn ($c) => (string) $c['client_id']);
        $clients = Client::whereIn('id', array_filter(array_column($groups, 'client_id')))->get()->keyBy('id');

        return collect($groups)->map(fn ($g) => ['client' => $clients[$g['client_id']] ?? null] + $this->figures($g))
            ->sortBy(fn ($r) => [$r['client'] === null ? 1 : 0, $r['client']?->name ?? ''])->values()->all();
    }

    /** One entry per local day in the range, including empty days. @return list<array{date: string, seconds: int, real_seconds: int, ledger_seconds: int, adjusted: bool}> */
    public function byDay(DateRange $range): array
    {
        $groups = collect($this->group($this->cells($range), fn ($c) => $c['date']))->keyBy('date');

        return array_map(fn ($day) => ['date' => $day['date']] + $this->figures($groups[$day['date']] ?? null), $range->days());
    }

    /** @return list<array{user: User, seconds: int, real_seconds: int, ledger_seconds: int, adjusted: bool}> */
    public function byPerson(DateRange $range): array
    {
        throw_unless($this->viewer->role === Role::Admin, AuthorizationException::class);

        $groups = $this->group($this->cells($range), fn ($c) => (string) $c['user_id']);
        $users = User::whereIn('id', array_column($groups, 'user_id'))->get()->keyBy('id');

        return collect($groups)->map(fn ($g) => ['user' => $users[$g['user_id']]] + $this->figures($g))
            ->sortBy(fn ($r) => $r['user']->name)->values()->all();
    }

    /**
     * Per local day and project (and per person for admins), for the CSV export and tables.
     *
     * @return list<array{date: string, person: ?User, client: ?Client, project: ?Project, seconds: int, real_seconds: int, ledger_seconds: int, adjusted: bool}>
     */
    public function rows(DateRange $range): array
    {
        $withPerson = $this->viewer->role === Role::Admin;
        $groups = $this->group($this->cells($range), fn ($c) => $c['date'].'|'.$c['project_id'].($withPerson ? '|'.$c['user_id'] : ''));
        $projects = Project::with('client')->whereIn('id', array_filter(array_column($groups, 'project_id')))->get()->keyBy('id');
        $users = $withPerson ? User::whereIn('id', array_column($groups, 'user_id'))->get()->keyBy('id') : collect();

        $out = array_map(function ($g) use ($projects, $users, $withPerson) {
            $project = $projects[$g['project_id']] ?? null;

            return [
                'date' => $g['date'],
                'person' => $withPerson ? $users[$g['user_id']] : null,
                'client' => $project?->client,
                'project' => $project,
            ] + $this->figures($g);
        }, $groups);

        usort($out, fn ($a, $b) => [$a['date'], $a['person']?->name, $a['client']?->name, $a['project']?->name]
            <=> [$b['date'], $b['person']?->name, $b['client']?->name, $b['project']?->name]);

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function cells(DateRange $range): array
    {
        $days = $range->days();
        if ($days === []) {
            return [];
        }

        return DailyTotals::compute($days[0]['date'], $days[array_key_last($days)]['date'], fn (Builder $q) => $this->scope($q));
    }

    /**
     * Sum cells that share a key. Each group keeps the first cell's user_id, project_id and date.
     *
     * @param  list<array<string, mixed>>  $cells
     * @return list<array<string, mixed>>
     */
    private function group(array $cells, callable $key): array
    {
        $groups = [];
        foreach ($cells as $c) {
            $g = &$groups[$key($c)];
            $g ??= ['user_id' => $c['user_id'], 'project_id' => $c['project_id'], 'date' => $c['date'],
                'client_id' => $c['client_id'] ?? null, 'billable' => 0, 'real' => 0, 'ledger' => 0, 'adjusted' => false];
            $g['billable'] += $c['billable'];
            $g['real'] += $c['real'];
            $g['ledger'] += $c['ledger'];
            $g['adjusted'] = $g['adjusted'] || $c['adjusted'];
            unset($g);
        }

        return array_values($groups);
    }

    /** @param  array<string, mixed>|null  $g @return array{seconds: int, real_seconds: int, ledger_seconds: int, adjusted: bool} */
    private function figures(?array $g): array
    {
        return [
            'seconds' => (int) ($g['billable'] ?? 0),
            'real_seconds' => (int) ($g['real'] ?? 0),
            'ledger_seconds' => (int) ($g['ledger'] ?? 0),
            'adjusted' => (bool) ($g['adjusted'] ?? false),
        ];
    }

    private function scope(Builder $query): void
    {
        match ($this->viewer->role) {
            Role::Individual => $query->where('user_id', $this->viewer->id),
            Role::Project => $query->whereIn('project_id', fn ($q) => $q->select('project_id')->from('project_user')
                ->where('user_id', $this->viewer->id)->whereNull('removed_at')),
            Role::Accounting => $query->whereNotNull('project_id'),
            Role::Admin => null,
        };
    }
}
