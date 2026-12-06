@php
    $hm = fn (int $m) => ($m < 0 ? '-' : '+').intdiv(abs($m), 60).':'.sprintf('%02d', abs($m) % 60);
@endphp
<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">{{ __('Time entries') }}</h2></x-slot>
    <div class="py-8 max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
        @if (session('status'))<p class="text-green-700">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="text-red-700">{{ $errors->first() }}</p>@endif

        <form method="POST" action="{{ route('entries.store') }}" class="bg-white p-4 shadow sm:rounded-lg grid gap-3 md:grid-cols-6">
            @csrf
            <label class="text-sm">Type
                <select name="kind" class="border-gray-300 rounded-md block w-full">
                    <option value="manual" @selected(old('kind') === 'manual')>Add time</option>
                    <option value="adjustment" @selected(old('kind') === 'adjustment')>Adjust (+/-)</option>
                </select>
            </label>
            <label class="text-sm md:col-span-2">Project
                <select name="project_id" required class="border-gray-300 rounded-md block w-full">
                    @foreach ($projects as $p)<option value="{{ $p->id }}" @selected((int) old('project_id') === $p->id)>{{ $p->name }}</option>@endforeach
                </select>
            </label>
            <label class="text-sm">Day
                <input type="date" name="work_date" value="{{ old('work_date', $today) }}" max="{{ $today }}" required class="border-gray-300 rounded-md block w-full">
            </label>
            <label class="text-sm">Time
                <input name="duration" value="{{ old('duration') }}" placeholder="1h30m, 45m, -20m" required class="border-gray-300 rounded-md block w-full">
            </label>
            <div></div>
            <label class="text-sm md:col-span-5">Note (required, kept in the audit trail)
                <input name="note" value="{{ old('note') }}" maxlength="500" required class="border-gray-300 rounded-md block w-full">
            </label>
            <div class="flex items-end"><x-primary-button>{{ __('Save') }}</x-primary-button></div>
        </form>

        <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-gray-500"><tr>
                    <th class="p-3">Day</th><th class="p-3">Project</th><th class="p-3 text-right">Time</th><th class="p-3">Type</th><th class="p-3">Note</th><th class="p-3">Entered</th><th class="p-3"></th>
                </tr></thead>
                <tbody class="divide-y">
                @forelse ($entries as $e)
                    <tr>
                        <td class="p-3 whitespace-nowrap">{{ $e->work_date->format('Y-m-d') }}</td>
                        <td class="p-3">{{ $e->project?->name }}</td>
                        <td class="p-3 text-right tabular-nums">{{ $hm($e->minutes) }}</td>
                        <td class="p-3">
                            {{ $e->kind->value }}
                            @if ($reversed->has($e->uuid))<span class="text-xs text-amber-600">reversed</span>@endif
                        </td>
                        <td class="p-3">{{ $e->note }}</td>
                        <td class="p-3 text-gray-500 whitespace-nowrap">{{ $e->created_at->format('Y-m-d H:i') }} · {{ $e->source }}</td>
                        <td class="p-3">
                            @if ($e->kind->value !== 'reversal' && ! $reversed->has($e->uuid))
                                <form method="POST" action="{{ route('entries.undo', $e->uuid) }}" class="flex gap-2">
                                    @csrf
                                    <input name="note" placeholder="Why undo?" required maxlength="500" class="border-gray-300 rounded-md text-xs">
                                    <button class="text-indigo-600 text-xs">Undo</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="p-6 text-gray-500">No manual time or adjustments yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="text-xs text-gray-500">Entries are never edited or deleted. Undoing one adds a reversing row, so project and accounting can see what changed and why.</p>
    </div>
</x-app-layout>
