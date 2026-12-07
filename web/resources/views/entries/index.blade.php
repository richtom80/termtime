@php
    $hm = fn (int $m) => ($m < 0 ? '-' : '+').intdiv(abs($m), 60).':'.sprintf('%02d', abs($m) % 60);
@endphp
<x-app-layout>
    <x-slot name="header">{{ __('Entries') }} <span class="ml-1 font-normal text-mute">manual time and adjustments</span></x-slot>

    <div class="space-y-4">
        @if (session('status'))<p class="flash-ok">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="flash-err">{{ $errors->first() }}</p>@endif

        <form method="POST" action="{{ route('entries.store') }}" class="card p-4">
            @csrf
            <div class="grid gap-3 md:grid-cols-12">
                <label class="md:col-span-2"><span class="field-label">Type</span>
                    <select name="kind">
                        <option value="manual" @selected(old('kind') === 'manual')>Add time</option>
                        <option value="adjustment" @selected(old('kind') === 'adjustment')>Adjust (+/-)</option>
                    </select>
                </label>
                <label class="md:col-span-4"><span class="field-label">Project</span>
                    <select name="project_id" required>
                        @foreach ($projects as $p)<option value="{{ $p->id }}" @selected((int) old('project_id') === $p->id)>{{ $p->name }}</option>@endforeach
                    </select>
                </label>
                <label class="md:col-span-2"><span class="field-label">Day</span>
                    <input type="date" name="work_date" value="{{ old('work_date', $today) }}" max="{{ $today }}" required class="num">
                </label>
                <label class="md:col-span-2"><span class="field-label">Time</span>
                    <input name="duration" value="{{ old('duration') }}" placeholder="1h30m or -20m" required class="num">
                </label>
                <div class="md:col-span-2"></div>
                <label class="md:col-span-10"><span class="field-label">Note (required, kept in the audit trail)</span>
                    <input name="note" value="{{ old('note') }}" maxlength="500" required placeholder="Why is this being added or changed?">
                </label>
                <div class="flex items-end md:col-span-2"><x-primary-button class="w-full">{{ __('Save entry') }}</x-primary-button></div>
            </div>
        </form>

        <div class="card overflow-x-auto">
            <table class="data">
                <thead>
                    <tr><th>Day</th><th>Project</th><th class="num">Time</th><th>Type</th><th class="w-full">Note</th><th>Entered</th><th></th></tr>
                </thead>
                <tbody>
                @forelse ($entries as $e)
                    <tr>
                        <td class="num whitespace-nowrap">{{ $e->work_date->format('Y-m-d') }}</td>
                        <td class="whitespace-nowrap font-medium">{{ $e->project?->name }}</td>
                        <td class="num font-medium {{ $e->minutes < 0 ? 'text-clock-ink' : '' }}">{{ $hm($e->minutes) }}</td>
                        <td class="whitespace-nowrap">
                            <span class="chip {{ $e->kind->value === 'manual' ? 'chip-prompt' : 'chip-clock' }}">{{ $e->kind->value }}</span>
                            @if ($reversed->has($e->uuid))<span class="chip chip-mute">reversed</span>@endif
                        </td>
                        <td class="max-w-md truncate" title="{{ $e->note }}">{{ $e->note }}</td>
                        <td class="num whitespace-nowrap text-xs text-mute">{{ $e->created_at->format('Y-m-d H:i') }} · {{ $e->source }}</td>
                        <td class="whitespace-nowrap">
                            @if ($e->kind->value !== 'reversal' && ! $reversed->has($e->uuid))
                                <form method="POST" action="{{ route('entries.undo', $e->uuid) }}" class="flex items-center gap-1.5" x-data="{ open: false }">
                                    @csrf
                                    <input x-show="open" x-cloak name="note" placeholder="Why undo?" required maxlength="500" class="!w-44">
                                    <button type="button" x-show="!open" @click="open = true" class="btn btn-quiet">Undo</button>
                                    <button x-show="open" x-cloak class="btn btn-danger">Undo</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="!h-24 text-center text-mute">Nothing here yet. Add time Termtime couldn't record, or correct a day above.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="text-xs text-faint">Entries are never edited or deleted. Undoing one adds a reversing row, so project and accounting can see what changed and why.</p>
    </div>
</x-app-layout>
