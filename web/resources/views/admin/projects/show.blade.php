<x-app-layout>
    <x-slot name="header">{{ $project->name }} @if($project->client)<span class="ml-1 font-normal text-mute">{{ $project->client->name }}</span>@endif</x-slot>
    <div class="max-w-xl">
        @if (session('status'))<p class="flash-ok mb-4">{{ session('status') }}</p>@endif
        <form method="POST" action="{{ route('admin.projects.users', $project) }}" class="card space-y-3 p-5">
            @csrf @method('PUT')
            <p class="text-mute">Assigned people can record and see time on this project according to their role.</p>
            <div class="divide-y divide-line/60 rounded-md border border-line">
                @foreach ($users as $u)
                    <label class="flex items-center gap-3 px-3 py-2 hover:bg-raised/60">
                        <input type="checkbox" name="user_ids[]" value="{{ $u->id }}" @checked(in_array($u->id, $assigned))>
                        <span class="flex-1">{{ $u->name }}</span>
                        <span class="chip chip-mute">{{ $u->role->label() }}</span>
                    </label>
                @endforeach
            </div>
            <div class="flex items-center gap-2">
                <x-primary-button>{{ __('Save assignments') }}</x-primary-button>
                <a href="{{ route('admin.projects.index') }}" class="btn btn-quiet">Back</a>
            </div>
        </form>
    </div>
</x-app-layout>
