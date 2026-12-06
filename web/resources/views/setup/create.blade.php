<x-guest-layout>
    <h1 class="text-xl font-semibold text-gray-800">Welcome to Termtime</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">Create the first account. It becomes the administrator who adds everyone else, clients and projects. This page disappears once it's done.</p>

    <form method="POST" action="{{ route('setup.store') }}">
        @csrf
        <div>
            <x-input-label for="name" :value="__('Your name')" />
            <x-text-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-input-label for="timezone" :value="__('Timezone (decides where each day ends in reports)')" />
            <x-text-input id="timezone" class="block mt-1 w-full" type="text" name="timezone" :value="old('timezone', 'UTC')" list="tz" required />
            <datalist id="tz">@foreach ($timezones as $tz)<option value="{{ $tz }}">@endforeach</datalist>
            <x-input-error :messages="$errors->get('timezone')" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password (12+ characters)')" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-input-label for="password_confirmation" :value="__('Confirm password')" />
            <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
        </div>
        <div class="mt-6">
            <x-primary-button>{{ __('Create admin account') }}</x-primary-button>
        </div>
    </form>
    <script>
        // Prefill the browser's timezone unless the form was re-shown with a value.
        const tz = document.getElementById('timezone');
        if (tz.value === 'UTC') { try { tz.value = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; } catch (e) {} }
    </script>
</x-guest-layout>
