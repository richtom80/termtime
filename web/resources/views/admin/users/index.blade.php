<x-app-layout>
    <x-slot name="header">{{ __('Users') }} <span class="ml-1 font-normal text-mute num">{{ count($users) }}</span></x-slot>
    <div class="space-y-4">
        @if (session('status'))<p class="flash-ok">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="flash-err">{{ $errors->first() }}</p>@endif

        <form method="POST" action="{{ route('admin.users.store') }}" class="card p-4">
            @csrf
            <p class="mb-3 font-medium">Add a user</p>
            <div class="grid gap-3 md:grid-cols-6">
                <input name="name" placeholder="Name" required aria-label="Name">
                <input name="email" type="email" placeholder="Email" required aria-label="Email">
                <select name="role" aria-label="Role">
                    @foreach ($roles as $r)<option value="{{ $r->value }}">{{ $r->label() }}</option>@endforeach
                </select>
                <input name="timezone" value="UTC" list="tz" aria-label="Timezone" class="num">
                <input name="password" type="password" placeholder="Temporary password (12+)" required aria-label="Password">
                <x-primary-button>{{ __('Add user') }}</x-primary-button>
            </div>
        </form>
        <datalist id="tz">@foreach ($timezones as $tz)<option value="{{ $tz }}">@endforeach</datalist>

        <div class="card divide-y divide-line/60">
            @foreach ($users as $u)
                <form method="POST" action="{{ route('admin.users.update', $u) }}" class="grid items-center gap-2 p-3 md:grid-cols-[1.2fr_1.4fr_1fr_1.2fr_1fr_1.3fr_auto]">
                    @csrf @method('PATCH')
                    <input name="name" value="{{ $u->name }}" aria-label="Name">
                    <span class="truncate text-mute" title="{{ $u->email }}">{{ $u->email }}</span>
                    <select name="role" aria-label="Role">
                        @foreach ($roles as $r)<option value="{{ $r->value }}" @selected($u->role === $r)>{{ $r->label() }}</option>@endforeach
                    </select>
                    <input name="timezone" value="{{ $u->timezone }}" list="tz" aria-label="Timezone" class="num">
                    <select name="active" aria-label="Status">
                        <option value="1" @selected($u->active)>Active</option>
                        <option value="0" @selected(! $u->active)>Deactivated</option>
                    </select>
                    <input name="password" type="password" placeholder="New password (optional)" aria-label="New password">
                    <x-secondary-button type="submit">{{ __('Save') }}</x-secondary-button>
                </form>
            @endforeach
        </div>
    </div>
</x-app-layout>
