@php
    $hm = fn (int $s) => intdiv($s, 3600).':'.sprintf('%02d', intdiv($s % 3600, 60));
    $max = max(1, collect($data)->max('seconds') ?? 1);
    $label = ['today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'This week', 'last-week' => 'Last week', 'month' => 'This month', 'last-month' => 'Last month', 'custom' => 'Custom'];
@endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">{{ __('Reports') }} <span class="text-gray-500 text-base">· {{ $range->label() }}</span></h2>
    </x-slot>
    <div class="py-8 max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
        @if ($error)<p class="text-red-700">{{ $error }}</p>@endif

        <form method="GET" action="{{ route('reports.index') }}" class="bg-white p-4 shadow sm:rounded-lg flex flex-wrap gap-3 items-end">
            <input type="hidden" name="view" value="{{ $view }}">
            <label class="text-sm">Range
                <select name="range" class="border-gray-300 rounded-md block">
                    @foreach ($ranges as $r)<option value="{{ $r }}" @selected($rangeKey === $r)>{{ $label[$r] }}</option>@endforeach
                </select>
            </label>
            <label class="text-sm">From <input type="date" name="from" value="{{ request('from') }}" class="border-gray-300 rounded-md block"></label>
            <label class="text-sm">To <input type="date" name="to" value="{{ request('to') }}" class="border-gray-300 rounded-md block"></label>
            <x-primary-button>{{ __('Show') }}</x-primary-button>
            <a class="text-indigo-600 text-sm ms-auto" href="{{ route('reports.csv', array_merge($query, ['view' => $view])) }}">Download CSV</a>
        </form>

        <div class="flex gap-4 border-b">
            @foreach ($views as $v)
                <a href="{{ route('reports.index', array_merge($query, ['view' => $v])) }}"
                   class="pb-2 {{ $view === $v ? 'border-b-2 border-indigo-500 font-medium' : 'text-gray-500' }}">{{ ucfirst($v) }}</a>
            @endforeach
        </div>

        <div class="bg-white shadow sm:rounded-lg">
            <table class="w-full text-sm">
                <tbody class="divide-y">
                @forelse ($data as $row)
                    <tr>
                        <td class="p-3 w-1/3">
                            @switch($view)
                                @case('projects')
                                    {{ $row['project']?->name ?? '(unassigned)' }}
                                    @if($row['client'])<span class="text-gray-500">· {{ $row['client']->name }}</span>@endif
                                    @if($row['project']?->archived_at)<span class="text-xs text-gray-400">archived</span>@endif
                                    @break
                                @case('clients') {{ $row['client']?->name ?? '(no client)' }} @break
                                @case('days') {{ $row['date'] }} @break
                                @case('people') {{ $row['user']->name }} @break
                            @endswitch
                        </td>
                        <td class="p-3">
                            <div class="bg-indigo-100 h-3 rounded" style="width: {{ round($row['seconds'] / $max * 100) }}%"></div>
                        </td>
                        <td class="p-3 text-right tabular-nums">
                            {{ $hm($row['seconds']) }}
                            @if ($row['real_seconds'] !== $row['seconds'])<span class="block text-xs text-gray-400">real {{ $hm($row['real_seconds']) }}</span>@endif
                            @if ($row['adjusted'])<span class="block text-xs text-amber-600" title="Includes manual time or adjustments">adjusted</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="p-6 text-gray-500">No time recorded in this range.</td></tr>
                @endforelse
                </tbody>
                <tfoot><tr class="font-medium"><td class="p-3">Total</td><td></td><td class="p-3 text-right tabular-nums">{{ $hm($total) }}</td></tr></tfoot>
            </table>
        </div>
    </div>
</x-app-layout>
