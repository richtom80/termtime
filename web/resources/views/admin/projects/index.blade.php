<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">{{ __('Projects') }}</h2></x-slot>
    <div class="py-8 max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-8">
        @if (session('status'))<p class="text-green-700">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="text-red-700">{{ $errors->first() }}</p>@endif
        <form method="POST" action="{{ route('admin.projects.store') }}" class="bg-white p-4 shadow sm:rounded-lg flex gap-3">
            @csrf
            <input name="name" placeholder="Project name" required class="border-gray-300 rounded-md flex-1">
            <select name="client_id" class="border-gray-300 rounded-md">
                <option value="">No client</option>
                @foreach ($clients as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
            </select>
            <x-primary-button>{{ __('Add project') }}</x-primary-button>
        </form>
        <div class="bg-white shadow sm:rounded-lg divide-y">
            @foreach ($projects as $p)
                <form method="POST" action="{{ route('admin.projects.update', $p) }}" class="p-3 flex gap-3 items-center">
                    @csrf @method('PATCH')
                    <input name="name" value="{{ $p->name }}" class="border-gray-300 rounded-md flex-1">
                    <select name="client_id" class="border-gray-300 rounded-md">
                        <option value="">No client</option>
                        @foreach ($clients as $c)<option value="{{ $c->id }}" @selected($p->client_id === $c->id)>{{ $c->name }}</option>@endforeach
                        @if ($p->client && $p->client->archived_at)<option value="{{ $p->client_id }}" selected>{{ $p->client->name }} (archived)</option>@endif
                    </select>
                    <select name="archived" class="border-gray-300 rounded-md">
                        <option value="0" @selected(! $p->archived_at)>Active</option>
                        <option value="1" @selected($p->archived_at)>Archived</option>
                    </select>
                    <x-secondary-button type="submit">{{ __('Save') }}</x-secondary-button>
                    <a href="{{ route('admin.projects.show', $p) }}" class="text-indigo-600 text-sm">People</a>
                </form>
            @endforeach
        </div>
    </div>
</x-app-layout>
