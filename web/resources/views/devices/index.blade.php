<x-app-layout>
    <x-slot name="header">{{ __('Devices') }} <span class="ml-1 font-normal text-mute">Macs that upload to this account</span></x-slot>
    <div class="max-w-4xl space-y-4">
        @if (session('status'))<p class="flash-ok">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="flash-err">{{ $errors->first() }}</p>@endif
        <form method="POST" action="{{ route('devices.store') }}" class="card flex gap-3 p-4">
            @csrf
            <input name="name" placeholder="Computer name, e.g. Work MacBook" required class="flex-1">
            <x-primary-button>{{ __('Add device') }}</x-primary-button>
        </form>
        @forelse ($devices as $d)
            <div class="card p-4">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="flex items-center gap-2 font-medium">
                            <span class="inline-block h-2 w-2 rounded-full {{ $d->last_seen_at && $d->last_seen_at->gt(now()->subDay()) ? 'bg-prompt' : 'bg-faint' }}"></span>
                            {{ $d->name }}
                        </p>
                        <p class="mt-0.5 text-xs text-mute">Last seen <span class="num">{{ $d->last_seen_at?->diffForHumans() ?? 'never' }}</span></p>
                    </div>
                    <form method="POST" action="{{ route('devices.destroy', $d) }}">
                        @csrf @method('DELETE')
                        <x-danger-button type="submit">{{ __('Revoke') }}</x-danger-button>
                    </form>
                </div>
                @if ($d->settings)
                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 border-t border-line pt-3 text-xs sm:grid-cols-[auto_1fr_auto_1fr]">
                        @foreach ($d->settings as $key => $value)
                            <dt class="font-mono text-faint">{{ $key }}</dt>
                            <dd class="num">{{ is_scalar($value) ? (is_bool($value) ? ($value ? 'true' : 'false') : $value) : json_encode($value) }}</dd>
                        @endforeach
                    </dl>
                @else
                    <p class="mt-3 border-t border-line pt-3 text-xs text-faint">No settings reported yet. They arrive with the first sync.</p>
                @endif
            </div>
        @empty
            <div class="card p-8 text-center text-mute">No devices yet. Add one to get a token for your Mac.</div>
        @endforelse
    </div>
</x-app-layout>
