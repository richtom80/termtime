@php
    // h:mm, with a sign when asked (adjustments and rounding are differences).
    $hm = function (int $s, bool $signed = false) {
        $m = intdiv(abs($s) + 30, 60);
        $sign = $s < 0 ? '-' : ($signed && $s > 0 ? '+' : '');
        return $sign.intdiv($m, 60).':'.sprintf('%02d', $m % 60);
    };
    $max = max(1, collect($data)->max('seconds') ?? 1);
    $label = ['today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'This week', 'last-week' => 'Last week', 'month' => 'This month', 'last-month' => 'Last month', 'custom' => 'Custom'];
    $pct = fn (int $s) => round(max(0, $s) / $max * 100, 2);
@endphp
<x-app-layout>
    <x-slot name="header">{{ __('Reports') }} <span class="ml-1 font-normal text-mute">{{ $range->label() }}</span></x-slot>
    <x-slot name="actions">
        <a class="btn" href="{{ route('reports.xlsx', array_merge($query, ['view' => $view])) }}"><x-icon name="download" /> Export Excel</a>
        <a class="btn btn-quiet" href="{{ route('reports.csv', array_merge($query, ['view' => $view])) }}">CSV</a>
    </x-slot>

    <div class="space-y-4" x-data="{ custom: {{ $rangeKey === 'custom' ? 'true' : 'false' }} }">
        @if ($error)<p class="flash-err">{{ $error }}</p>@endif

        {{-- Range and view --}}
        <div class="flex flex-wrap items-center gap-3">
            <div class="seg" role="group" aria-label="Range">
                @foreach (array_diff($ranges, ['custom']) as $r)
                    <a href="{{ route('reports.index', ['view' => $view, 'range' => $r]) }}" class="{{ $rangeKey === $r ? 'on' : '' }}">{{ $label[$r] }}</a>
                @endforeach
                <button type="button" @click="custom = ! custom" class="{{ $rangeKey === 'custom' ? 'on' : '' }}">Custom</button>
            </div>
            <form x-show="custom" x-cloak method="GET" action="{{ route('reports.index') }}" class="flex items-center gap-2">
                <input type="hidden" name="view" value="{{ $view }}">
                <input type="hidden" name="range" value="custom">
                <input type="date" name="from" value="{{ request('from') }}" class="num !w-36" aria-label="From">
                <span class="text-faint">to</span>
                <input type="date" name="to" value="{{ request('to') }}" class="num !w-36" aria-label="To">
                <button class="btn btn-primary">Show</button>
            </form>
            <div class="seg ml-auto" role="group" aria-label="Group by">
                @foreach ($views as $v)
                    <a href="{{ route('reports.index', array_merge($query, ['view' => $v])) }}" class="{{ $view === $v ? 'on' : '' }}">{{ ucfirst($v) }}</a>
                @endforeach
            </div>
        </div>

        {{-- Totals --}}
        <dl class="card grid grid-cols-2 divide-x divide-line lg:grid-cols-4">
            <div class="p-4">
                <dt class="text-xs text-mute">Billable</dt>
                <dd class="num mt-1 text-2xl font-medium">{{ $hm($totals['billable']) }}</dd>
            </div>
            <div class="p-4">
                <dt class="text-xs text-mute">Recorded and entered</dt>
                <dd class="num mt-1 text-2xl font-medium text-mute">{{ $hm($totals['real']) }}</dd>
            </div>
            <div class="p-4">
                <dt class="text-xs text-mute">Manual and adjustments</dt>
                <dd class="num mt-1 text-2xl font-medium {{ $totals['ledger'] !== 0 ? 'text-clock-ink' : 'text-faint' }}">{{ $hm($totals['ledger'], true) }}</dd>
            </div>
            <div class="p-4">
                <dt class="text-xs text-mute">Added by rounding</dt>
                <dd class="num mt-1 text-2xl font-medium {{ $totals['rounding'] > 0 ? '' : 'text-faint' }}">{{ $hm($totals['rounding'], true) }}</dd>
            </div>
        </dl>

        @include('reports.charts')

        {{-- Table --}}
        <div class="card overflow-clip">
            <table class="data data-sticky">
                <thead>
                    <tr>
                        <th class="w-[28%]">{{ ['projects' => 'Project', 'clients' => 'Client', 'days' => 'Day', 'people' => 'Person'][$view] }}</th>
                        <th class="hidden md:table-cell">
                            <span class="inline-flex items-center gap-3 font-normal">
                                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-2 w-2 rounded-full bg-prompt"></span> recorded</span>
                                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-2 w-2 rounded-full bg-clock"></span> adjusted</span>
                                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-2 w-2 rounded-full border border-faint"></span> rounding</span>
                            </span>
                        </th>
                        <th class="num">Real</th>
                        <th class="num">Adjusted</th>
                        <th class="num">Billable</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($data as $row)
                    @php
                        $adjPos = min(max($row['ledger_seconds'], 0), $row['real_seconds']);
                        $recPart = $row['real_seconds'] - $adjPos;
                        $rndPart = max(0, $row['seconds'] - $row['real_seconds']);
                    @endphp
                    <tr>
                        <td>
                            @switch($view)
                                @case('projects')
                                    <span class="font-medium">{{ $row['project']?->name ?? '(unassigned)' }}</span>
                                    @if($row['client'])<span class="ml-1.5 text-mute">{{ $row['client']->name }}</span>@endif
                                    @if($row['project']?->archived_at)<span class="chip chip-mute ml-1.5">archived</span>@endif
                                    @break
                                @case('clients') <span class="font-medium">{{ $row['client']?->name ?? '(no client)' }}</span> @break
                                @case('days') <span class="num">{{ $row['date'] }}</span> @break
                                @case('people') <span class="font-medium">{{ $row['user']->name }}</span> @break
                            @endswitch
                        </td>
                        <td class="hidden w-full md:table-cell">
                            <div class="tbar" role="img" aria-label="Recorded {{ $hm($recPart) }}, adjusted {{ $hm($adjPos) }}, rounding {{ $hm($rndPart) }}">
                                <i class="rec" style="width: {{ $pct($recPart) }}%"></i><i class="adj" style="width: {{ $pct($adjPos) }}%"></i><i class="rnd" style="width: {{ $pct($rndPart) }}%"></i>
                            </div>
                        </td>
                        <td class="num text-mute">{{ $hm($row['real_seconds']) }}</td>
                        <td class="num whitespace-nowrap {{ $row['adjusted'] ? 'text-clock-ink' : 'text-faint' }}" @if ($row['adjusted']) title="Includes manual time or adjustments" @endif>
                            {{ $row['adjusted'] ? $hm($row['ledger_seconds'], true) : '–' }}
                        </td>
                        <td class="num font-medium">{{ $hm($row['seconds']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="!h-24 text-center text-mute">No time in this range. Pick a wider range, or add time under <a class="text-prompt-ink underline" href="{{ route('entries.index') }}">Entries</a>.</td></tr>
                @endforelse
                </tbody>
                @if ($data)
                <tfoot>
                    <tr class="border-t border-line bg-raised/50 font-medium">
                        <td class="px-3 py-2">Total</td>
                        <td class="hidden md:table-cell"></td>
                        <td class="num px-3 py-2 text-mute">{{ $hm($totals['real']) }}</td>
                        <td class="num px-3 py-2 {{ $totals['ledger'] !== 0 ? 'text-clock-ink' : 'text-faint' }}">{{ $totals['ledger'] !== 0 ? $hm($totals['ledger'], true) : '–' }}</td>
                        <td class="num px-3 py-2">{{ $hm($total) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
        <p class="text-xs text-faint">Billable is each person's time rounded up to their billing block, per project and day. Real is what was recorded plus manual time.</p>
    </div>
</x-app-layout>
