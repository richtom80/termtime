<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">{{ __('Clients') }}</h2></x-slot>
    <div class="py-8 max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-8">
        @if (session('status'))<p class="text-green-700">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="text-red-700">{{ $errors->first() }}</p>@endif
        <form method="POST" action="{{ route('admin.clients.store') }}" class="bg-white p-4 shadow sm:rounded-lg flex gap-3">
            @csrf
            <input name="name" placeholder="Client name" required class="border-gray-300 rounded-md flex-1">
            <x-primary-button>{{ __('Add client') }}</x-primary-button>
        </form>
        <div class="bg-white shadow sm:rounded-lg divide-y">
            @foreach ($clients as $c)
                <form method="POST" action="{{ route('admin.clients.update', $c) }}" class="p-3 flex gap-3 items-center">
                    @csrf @method('PATCH')
                    <input name="name" value="{{ $c->name }}" class="border-gray-300 rounded-md flex-1">
                    <span class="text-sm text-gray-500">{{ $c->projects_count }} projects</span>
                    <select name="archived" class="border-gray-300 rounded-md">
                        <option value="0" @selected(! $c->archived_at)>Active</option>
                        <option value="1" @selected($c->archived_at)>Archived</option>
                    </select>
                    <x-secondary-button type="submit">{{ __('Save') }}</x-secondary-button>
                </form>
            @endforeach
        </div>
    </div>
</x-app-layout>
