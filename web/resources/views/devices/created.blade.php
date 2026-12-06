<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">{{ __('Device added') }}: {{ $device->name }}</h2></x-slot>
    <div class="py-8 max-w-3xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white p-4 shadow sm:rounded-lg space-y-3">
            <p class="text-red-700 font-medium">Copy this now. It will not be shown again.</p>
            <p>Run this in Terminal on that Mac:</p>
            <pre class="bg-gray-100 p-3 rounded overflow-x-auto text-sm">termtime login --server {{ config('app.url') }} --token {{ $token }}</pre>
            <a href="{{ route('devices.index') }}" class="text-indigo-600">Back to devices</a>
        </div>
    </div>
</x-app-layout>
