<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">{{ __('Users') }}</h2></x-slot>
    <div class="py-8 max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-8">
        @if (session('status'))<p class="text-green-700">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="text-red-700">{{ $errors->first() }}</p>@endif

        <form method="POST" action="{{ route('admin.users.store') }}" class="bg-white p-4 shadow sm:rounded-lg grid gap-3 md:grid-cols-6">
            @csrf
            <input name="name" placeholder="Name" required class="border-gray-300 rounded-md">
            <input name="email" type="email" placeholder="Email" required class="border-gray-300 rounded-md">
            <select name="role" class="border-gray-300 rounded-md">
                @foreach ($roles as $r)<option value="{{ $r->value }}">{{ $r->label() }}</option>@endforeach
            </select>
            <input name="timezone" value="UTC" list="tz" class="border-gray-300 rounded-md">
            <input name="password" type="password" placeholder="Temporary password (12+)" required class="border-gray-300 rounded-md">
            <x-primary-button>{{ __('Add user') }}</x-primary-button>
        </form>
        <datalist id="tz">@foreach ($timezones as $tz)<option value="{{ $tz }}">@endforeach</datalist>

        <div class="bg-white shadow sm:rounded-lg divide-y">
            @foreach ($users as $u)
                <form method="POST" action="{{ route('admin.users.update', $u) }}" class="p-3 grid gap-2 md:grid-cols-7 items-center">
                    @csrf @method('PATCH')
                    <input name="name" value="{{ $u->name }}" class="border-gray-300 rounded-md">
                    <span class="text-sm text-gray-600 md:col-span-1">{{ $u->email }}</span>
                    <select name="role" class="border-gray-300 rounded-md">
                        @foreach ($roles as $r)<option value="{{ $r->value }}" @selected($u->role === $r)>{{ $r->label() }}</option>@endforeach
                    </select>
                    <input name="timezone" value="{{ $u->timezone }}" list="tz" class="border-gray-300 rounded-md">
                    <select name="active" class="border-gray-300 rounded-md">
                        <option value="1" @selected($u->active)>Active</option>
                        <option value="0" @selected(! $u->active)>Deactivated</option>
                    </select>
                    <input name="password" type="password" placeholder="New password (optional)" class="border-gray-300 rounded-md">
                    <x-secondary-button type="submit">{{ __('Save') }}</x-secondary-button>
                </form>
            @endforeach
        </div>
    </div>
</x-app-layout>
