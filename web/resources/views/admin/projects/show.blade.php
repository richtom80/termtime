<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">{{ $project->name }} @if($project->client)<span class="text-gray-500">· {{ $project->client->name }}</span>@endif</h2></x-slot>
    <div class="py-8 max-w-3xl mx-auto sm:px-6 lg:px-8">
        @if (session('status'))<p class="text-green-700 mb-4">{{ session('status') }}</p>@endif
        <form method="POST" action="{{ route('admin.projects.users', $project) }}" class="bg-white p-4 shadow sm:rounded-lg space-y-3">
            @csrf @method('PUT')
            <p class="text-sm text-gray-600">Assigned people can record and see time on this project according to their role.</p>
            @foreach ($users as $u)
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="user_ids[]" value="{{ $u->id }}" @checked(in_array($u->id, $assigned))>
                    {{ $u->name }} <span class="text-gray-500 text-sm">({{ $u->role->label() }})</span>
                </label>
            @endforeach
            <x-primary-button>{{ __('Save assignments') }}</x-primary-button>
            <a href="{{ route('admin.projects.index') }}" class="text-sm text-gray-600 ms-3">Back</a>
        </form>
    </div>
</x-app-layout>
