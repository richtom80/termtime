<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">{{ __('My devices') }}</h2></x-slot>
    <div class="py-8 max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
        @if (session('status'))<p class="text-green-700">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="text-red-700">{{ $errors->first() }}</p>@endif
        <form method="POST" action="{{ route('devices.store') }}" class="bg-white p-4 shadow sm:rounded-lg flex gap-3">
            @csrf
            <input name="name" placeholder="Computer name, e.g. Work MacBook" required class="border-gray-300 rounded-md flex-1">
            <x-primary-button>{{ __('Add device') }}</x-primary-button>
        </form>
        @forelse ($devices as $d)
            <div class="bg-white p-4 shadow sm:rounded-lg">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="font-medium">{{ $d->name }}</p>
                        <p class="text-sm text-gray-500">Last seen: {{ $d->last_seen_at?->diffForHumans() ?? 'never' }}</p>
                    </div>
                    <form method="POST" action="{{ route('devices.destroy', $d) }}">
                        @csrf @method('DELETE')
                        <x-danger-button type="submit">{{ __('Revoke') }}</x-danger-button>
                    </form>
                </div>
                @if ($d->settings)
                    <dl class="mt-3 text-sm grid grid-cols-2 gap-x-4 text-gray-700">
                        @foreach ($d->settings as $key => $value)
                            <dt class="font-mono">{{ $key }}</dt>
                            <dd>{{ is_scalar($value) ? $value : json_encode($value) }}</dd>
                        @endforeach
                    </dl>
                @else
                    <p class="mt-2 text-sm text-gray-400">No settings reported yet.</p>
                @endif
            </div>
        @empty
            <p class="text-gray-500">No devices yet. Add one to get a token for your Mac.</p>
        @endforelse
    </div>
</x-app-layout>
