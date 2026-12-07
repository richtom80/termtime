<x-app-layout>
    <x-slot name="header">{{ __('Clients') }} <span class="ml-1 font-normal text-mute num">{{ count($clients) }}</span></x-slot>
    <div class="max-w-4xl space-y-4">
        @if (session('status'))<p class="flash-ok">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="flash-err">{{ $errors->first() }}</p>@endif
        <form method="POST" action="{{ route('admin.clients.store') }}" class="card flex gap-3 p-4">
            @csrf
            <input name="name" placeholder="Client name" required class="flex-1" aria-label="Client name">
            <x-primary-button>{{ __('Add client') }}</x-primary-button>
        </form>
        <div class="card divide-y divide-line/60">
            @foreach ($clients as $c)
                <form method="POST" action="{{ route('admin.clients.update', $c) }}" class="flex items-center gap-3 p-3">
                    @csrf @method('PATCH')
                    <input name="name" value="{{ $c->name }}" class="flex-1" aria-label="Client name">
                    <span class="num whitespace-nowrap text-xs text-mute">{{ $c->projects_count }} {{ Str::plural('project', $c->projects_count) }}</span>
                    <select name="archived" class="!w-32" aria-label="Status">
                        <option value="0" @selected(! $c->archived_at)>Active</option>
                        <option value="1" @selected($c->archived_at)>Archived</option>
                    </select>
                    <x-secondary-button type="submit">{{ __('Save') }}</x-secondary-button>
                </form>
            @endforeach
        </div>
    </div>
</x-app-layout>
