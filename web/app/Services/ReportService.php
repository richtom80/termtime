<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Support\DateRange;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The only place reports read time_segments. Every query is scoped to what the viewer's role may see:
 *  individual: their own segments (history is theirs even after an assignment is removed)
 *  project:    all people's time on projects they are currently assigned to; never unassigned time or people
 *  accounting: all projects and clients; never unassigned time or people
 *  admin:      everything
 */
class ReportService
{
    private function __construct(private readonly User $viewer) {}

    public static function for(User $viewer): self
    {
        return new self($viewer);
    }

    /** @return list<array{project: ?Project, client: ?Client, seconds: int}> */
    public function byProject(DateRange $range): array
    {
        $rows = $this->aggregate($range->start, $range->end, ['project_id' => 'ts.project_id']);
        $projects = Project::with('client')->whereIn('id', $rows->pluck('project_id')->filter())->get()->keyBy('id');

        return $rows->map(fn ($r) => [
            'project' => $projects[$r->project_id] ?? null,
            'client' => ($projects[$r->project_id] ?? null)?->client,
            'seconds' => (int) $r->seconds,
        ])->sortBy(fn ($r) => [$r['project'] === null ? 1 : 0, $r['client']?->name ?? '', $r['project']?->name ?? ''])
            ->values()->all();
    }

    /** @return list<array{client: ?Client, seconds: int}> */
    public function byClient(DateRange $range): array
    {
        $rows = $this->aggregate($range->start, $range->end, ['client_id' => 'p.client_id']);
        $clients = Client::whereIn('id', $rows->pluck('client_id')->filter())->get()->keyBy('id');

        return $rows->map(fn ($r) => ['client' => $clients[$r->client_id] ?? null, 'seconds' => (int) $r->seconds])
            ->sortBy(fn ($r) => [$r['client'] === null ? 1 : 0, $r['client']?->name ?? ''])->values()->all();
    }

    /** One entry per local day in the range, including empty days. @return list<array{date: string, seconds: int}> */
    public function byDay(DateRange $range): array
    {
        return array_map(fn ($day) => [
            'date' => $day['date'],
            'seconds' => (int) ($this->aggregate($day['start'], $day['end'], [])->first()->seconds ?? 0),
        ], $range->days());
    }

    /** @return list<array{user: User, seconds: int}> */
    public function byPerson(DateRange $range): array
    {
        throw_unless($this->viewer->role === Role::Admin, AuthorizationException::class);

        $rows = $this->aggregate($range->start, $range->end, ['user_id' => 'ts.user_id']);
        $users = User::whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');

        return $rows->map(fn ($r) => ['user' => $users[$r->user_id], 'seconds' => (int) $r->seconds])
            ->sortBy(fn ($r) => $r['user']->name)->values()->all();
    }

    /**
     * Per local day and project (and per person for admins), for the CSV export and tables.
     *
     * @return list<array{date: string, person: ?User, client: ?Client, project: ?Project, seconds: int}>
     */
    public function rows(DateRange $range): array
    {
        $withPerson = $this->viewer->role === Role::Admin;
        $group = ['project_id' => 'ts.project_id'] + ($withPerson ? ['user_id' => 'ts.user_id'] : []);
        $out = [];

        foreach ($range->days() as $day) {
            $rows = $this->aggregate($day['start'], $day['end'], $group);
            $projects = Project::with('client')->whereIn('id', $rows->pluck('project_id')->filter())->get()->keyBy('id');
            $users = $withPerson ? User::whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id') : collect();

            foreach ($rows as $r) {
                $project = $projects[$r->project_id] ?? null;
                $out[] = [
                    'date' => $day['date'],
                    'person' => $withPerson ? $users[$r->user_id] : null,
                    'client' => $project?->client,
                    'project' => $project,
                    'seconds' => (int) $r->seconds,
                ];
            }
        }

        usort($out, fn ($a, $b) => [$a['date'], $a['person']?->name, $a['client']?->name, $a['project']?->name]
            <=> [$b['date'], $b['person']?->name, $b['client']?->name, $b['project']?->name]);

        return $out;
    }

    /**
     * @param  array<string, string>  $group  alias => column
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function aggregate(CarbonInterface $from, CarbonInterface $to, array $group)
    {
        $fromS = $from->utc()->format('Y-m-d H:i:s');
        $toS = $to->utc()->format('Y-m-d H:i:s');

        $query = DB::table('time_segments as ts')
            ->leftJoin('projects as p', 'p.id', '=', 'ts.project_id')
            ->where('ts.started_at', '<', $toS)
            ->where('ts.ended_at', '>', $fromS);

        $this->scope($query);

        [$expr, $bindings] = $this->clippedSeconds($fromS, $toS);
        $query->selectRaw("SUM({$expr}) as seconds", $bindings);

        foreach ($group as $alias => $column) {
            $query->addSelect("{$column} as {$alias}")->groupBy($column);
        }

        return $query->get()->filter(fn ($r) => (int) $r->seconds > 0)->values();
    }

    private function scope(Builder $query): void
    {
        match ($this->viewer->role) {
            Role::Individual => $query->where('ts.user_id', $this->viewer->id),
            Role::Project => $query->whereIn('ts.project_id', fn ($q) => $q->select('project_id')->from('project_user')
                ->where('user_id', $this->viewer->id)->whereNull('removed_at')),
            Role::Accounting => $query->whereNotNull('ts.project_id'),
            Role::Admin => null,
        };
    }

    /** Seconds of each segment that fall inside [from, to), computed in SQL. @return array{0: string, 1: list<string>} */
    private function clippedSeconds(string $from, string $to): array
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return [
                "(strftime('%s', min(ts.ended_at, ?)) - strftime('%s', max(ts.started_at, ?)))",
                [$to, $from],
            ];
        }

        return ['TIMESTAMPDIFF(SECOND, GREATEST(ts.started_at, ?), LEAST(ts.ended_at, ?))', [$from, $to]];
    }
}
