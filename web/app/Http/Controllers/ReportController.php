<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use App\Services\XlsxWriter;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const RANGES = ['today', 'yesterday', 'week', 'last-week', 'month', 'last-month', 'custom'];

    private const VIEWS = ['projects', 'clients', 'days', 'people'];

    public function index(Request $request)
    {
        $user = $request->user();
        [$range, $error] = $this->range($request);
        $view = $this->view($request);
        $report = ReportService::for($user);

        $data = match ($view) {
            'projects' => $report->byProject($range),
            'clients' => $report->byClient($range),
            'days' => $report->byDay($range),
            'people' => $report->byPerson($range),
        };

        return view('reports.index', [
            'view' => $view,
            'range' => $range,
            'rangeKey' => $range->key,
            'error' => $error,
            'data' => $data,
            'total' => array_sum(array_column($data, 'seconds')),
            'totals' => $this->totals($data),
            'daily' => $report->byDay($range),
            'share' => $this->share($view === 'days' ? $report->byProject($range) : $data, $view === 'days' ? 'projects' : $view),
            'views' => array_filter(self::VIEWS, fn ($v) => $v !== 'people' || Gate::allows('view-people')),
            'query' => $request->only(['range', 'from', 'to']),
            'ranges' => self::RANGES,
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $user = $request->user();
        [$range] = $this->range($request);
        $withPerson = Gate::allows('view-people');
        $rows = ReportService::for($user)->rows($range);
        $name = 'termtime-'.$range->start->setTimezone($range->tz)->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows, $withPerson) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_merge(['date'], $withPerson ? ['person'] : [], ['client', 'project', 'hours', 'real_hours', 'adjustment_hours', 'adjusted']), ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, array_merge(
                    [$r['date']],
                    $withPerson ? [$this->cell($r['person']?->name)] : [],
                    [$this->cell($r['client']?->name), $this->cell($r['project']?->name ?? '(unassigned)'), number_format($r['seconds'] / 3600, 2, '.', ''), number_format($r['real_seconds'] / 3600, 2, '.', ''), number_format($r['ledger_seconds'] / 3600, 2, '.', ''), $r['adjusted'] ? 'yes' : 'no'],
                ), ',', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function xlsx(Request $request): Response
    {
        [$range] = $this->range($request);
        $withPerson = Gate::allows('view-people');
        $rows = ReportService::for($request->user())->rows($range);

        $headers = array_merge(['Date'], $withPerson ? ['Person'] : [], ['Client', 'Project', 'Billable hours', 'Real hours', 'Adjustment hours', 'Adjusted']);
        $body = array_map(fn ($r) => array_merge(
            [$r['date']],
            $withPerson ? [$r['person']?->name ?? ''] : [],
            [$r['client']?->name ?? '', $r['project']?->name ?? '(unassigned)',
                round($r['seconds'] / 3600, 2), round($r['real_seconds'] / 3600, 2), round($r['ledger_seconds'] / 3600, 2), $r['adjusted'] ? 'yes' : 'no'],
        ), $rows);

        $first = $withPerson ? 4 : 3; // zero-based column of "Billable hours"

        // One line per client and project over the whole range, summed from the same daily rows.
        $byProject = [];
        foreach ($rows as $r) {
            $key = ($r['client']?->id ?? 0).'-'.($r['project']?->id ?? 0);
            $byProject[$key] ??= ['client' => $r['client']?->name ?? '', 'project' => $r['project']?->name ?? '(unassigned)', 's' => 0, 'r' => 0, 'l' => 0, 'days' => []];
            $byProject[$key]['s'] += $r['seconds'];
            $byProject[$key]['r'] += $r['real_seconds'];
            $byProject[$key]['l'] += $r['ledger_seconds'];
            $byProject[$key]['days'][$r['date']] = true;
        }
        usort($byProject, fn ($a, $b) => [$a['client'], $a['project']] <=> [$b['client'], $b['project']]);
        $summary = array_map(fn ($p) => [$p['client'], $p['project'], round($p['s'] / 3600, 2), round($p['r'] / 3600, 2), round($p['l'] / 3600, 2), round(($p['s'] - $p['r']) / 3600, 2), count($p['days'])], $byProject);

        $bytes = XlsxWriter::build([
            ['name' => 'Summary', 'headers' => ['Client', 'Project', 'Billable hours', 'Real hours', 'Adjustment hours', 'Added by rounding', 'Days'],
                'rows' => $summary, 'sum' => [2, 3, 4, 5], 'widths' => [24, 28, 15, 12, 17, 18, 8]],
            ['name' => 'Daily', 'headers' => $headers, 'rows' => $body, 'sum' => [$first, $first + 1, $first + 2],
                'widths' => $withPerson ? [12, 22, 24, 28, 15, 12, 17, 10] : [12, 24, 28, 15, 12, 17, 10]],
        ]);
        $name = 'termtime-'.$range->start->setTimezone($range->tz)->format('Y-m-d').'.xlsx';

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    /**
     * The biggest six by billable time, with the rest folded into "Other", for the share chart.
     *
     * @param  list<array<string, mixed>>  $rows  rows of byProject, byClient or byPerson
     * @return list<array{name: string, seconds: int}>
     */
    private function share(array $rows, string $by): array
    {
        $named = array_map(fn ($r) => [
            'name' => match ($by) {
                'clients' => $r['client']?->name ?? '(no client)',
                'people' => $r['user']->name,
                default => $r['project']?->name ?? '(unassigned)',
            },
            'seconds' => $r['seconds'],
        ], $rows);
        usort($named, fn ($a, $b) => $b['seconds'] <=> $a['seconds']);

        $top = array_slice($named, 0, 6);
        $other = array_sum(array_column(array_slice($named, 6), 'seconds'));

        return $other > 0 ? [...$top, ['name' => 'Other', 'seconds' => $other]] : $top;
    }

    /**
     * @param  list<array{seconds: int, real_seconds: int, ledger_seconds: int}>  $data
     * @return array{billable: int, real: int, ledger: int, rounding: int}
     */
    private function totals(array $data): array
    {
        $billable = array_sum(array_column($data, 'seconds'));
        $real = array_sum(array_column($data, 'real_seconds'));

        return [
            'billable' => $billable,
            'real' => $real,
            'ledger' => array_sum(array_column($data, 'ledger_seconds')),
            'rounding' => $billable - $real,
        ];
    }

    /** @return array{0: DateRange, 1: ?string} */
    private function range(Request $request): array
    {
        $tz = $request->user()->timezone;
        $key = (string) $request->query('range', 'week');
        $key = in_array($key, self::RANGES, true) ? $key : 'week';

        try {
            return [DateRange::fromKey($key, $this->str($request, 'from'), $this->str($request, 'to'), $tz), null];
        } catch (InvalidArgumentException $e) {
            return [DateRange::fromKey('week', null, null, $tz), $e->getMessage()];
        }
    }

    private function view(Request $request): string
    {
        $view = (string) $request->query('view', 'projects');
        abort_if($view === 'people' && Gate::denies('view-people'), 403);

        return in_array($view, self::VIEWS, true) ? $view : 'projects';
    }

    private function str(Request $request, string $key): ?string
    {
        $v = $request->query($key);

        return is_string($v) ? $v : null;
    }

    /** Spreadsheet formula injection guard: a leading = + - @ tab or CR is neutralised. */
    private function cell(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
