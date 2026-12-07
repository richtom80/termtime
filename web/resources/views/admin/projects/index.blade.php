<x-app-layout>
    <x-slot name="header">{{ __('Projects') }} <span class="ml-1 font-normal text-mute num">{{ count($projects) }}</span></x-slot>
    <div class="max-w-5xl space-y-4">
        @if (session('status'))<p class="flash-ok">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="flash-err">{{ $errors->first() }}</p>@endif
        <form method="POST" action="{{ route('admin.projects.store') }}" class="card flex flex-wrap gap-3 p-4">
            @csrf
            <input name="name" placeholder="Project name" required class="min-w-48 flex-1" aria-label="Project name">
            <select name="client_id" class="!w-48" aria-label="Client">
                <option value="">No client</option>
                @foreach ($clients as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
            </select>
            <x-primary-button>{{ __('Add project') }}</x-primary-button>
        </form>
        <div class="card divide-y divide-line/60">
            @foreach ($projects as $p)
                <form method="POST" action="{{ route('admin.projects.update', $p) }}" class="flex flex-wrap items-center gap-3 p-3">
                    @csrf @method('PATCH')
                    <input name="name" value="{{ $p->name }}" class="min-w-48 flex-1" aria-label="Project name">
                    <select name="client_id" class="!w-48" aria-label="Client">
                        <option value="">No client</option>
                        @foreach ($clients as $c)<option value="{{ $c->id }}" @selected($p->client_id === $c->id)>{{ $c->name }}</option>@endforeach
                        @if ($p->client && $p->client->archived_at)<option value="{{ $p->client_id }}" selected>{{ $p->client->name }} (archived)</option>@endif
                    </select>
                    <select name="archived" class="!w-32" aria-label="Status">
                        <option value="0" @selected(! $p->archived_at)>Active</option>
                        <option value="1" @selected($p->archived_at)>Archived</option>
                    </select>
                    <x-secondary-button type="submit">{{ __('Save') }}</x-secondary-button>
                    <a href="{{ route('admin.projects.show', $p) }}" class="btn btn-quiet">People</a>
                </form>
            @endforeach
        </div>
    </div>
</x-app-layout>
