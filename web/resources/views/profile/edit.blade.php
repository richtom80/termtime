<x-app-layout>
    <x-slot name="header">{{ __('Profile') }}</x-slot>

    <div class="max-w-2xl space-y-4">
        <div class="card p-5">
            @include('profile.partials.update-profile-information-form')
        </div>
        <div class="card p-5">
            @include('profile.partials.update-password-form')
        </div>
    </div>
</x-app-layout>
