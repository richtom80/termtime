<x-app-layout>
    <x-slot name="header">{{ __('Device added') }} <span class="ml-1 font-normal text-mute">{{ $device->name }}</span></x-slot>
    <div class="max-w-3xl">
        <div class="card space-y-3 p-5">
            <p class="flash-err">Copy this now. The token is shown once and cannot be recovered.</p>
            <p class="text-mute">Run this in Terminal on that Mac:</p>
            <pre class="overflow-x-auto rounded-md border border-line bg-canvas p-3 text-sm"><span class="text-faint select-none">$ </span>termtime login --server {{ config('app.url') }} --token {{ $token }}</pre>
            <a href="{{ route('devices.index') }}" class="btn">Back to devices</a>
        </div>
    </div>
</x-app-layout>
