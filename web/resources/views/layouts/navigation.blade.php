<div class="flex h-full flex-col">
    <a href="{{ route('dashboard') }}" class="flex h-12 shrink-0 items-center gap-2.5 px-4">
        <x-application-logo class="h-6 w-6" />
        <span class="font-mono text-base font-medium tracking-tight">termtime</span>
    </a>

    <nav class="flex-1 space-y-5 overflow-y-auto px-2 py-3" aria-label="Main">
        <div class="space-y-0.5">
            <x-nav-link :href="route('reports.index')" :active="request()->routeIs('reports.*')" icon="reports">{{ __('Reports') }}</x-nav-link>
            <x-nav-link :href="route('entries.index')" :active="request()->routeIs('entries.*')" icon="entries">{{ __('Entries') }}</x-nav-link>
            <x-nav-link :href="route('devices.index')" :active="request()->routeIs('devices.*')" icon="devices">{{ __('Devices') }}</x-nav-link>
        </div>
        @can('admin')
            <div class="space-y-0.5">
                <p class="px-2.5 pb-1 text-xs text-faint">Admin</p>
                <x-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')" icon="users">{{ __('Users') }}</x-nav-link>
                <x-nav-link :href="route('admin.clients.index')" :active="request()->routeIs('admin.clients.*')" icon="clients">{{ __('Clients') }}</x-nav-link>
                <x-nav-link :href="route('admin.projects.index')" :active="request()->routeIs('admin.projects.*')" icon="projects">{{ __('Projects') }}</x-nav-link>
            </div>
        @endcan
    </nav>

    <div class="space-y-0.5 border-t border-line p-2">
        <x-nav-link :href="route('profile.edit')" :active="request()->routeIs('profile.*')" icon="profile">
            <span class="min-w-0">
                <span class="block truncate">{{ Auth::user()->name }}</span>
                <span class="block truncate text-xs font-normal text-faint">{{ Auth::user()->role->label() }}</span>
            </span>
        </x-nav-link>
        <button type="button" @click="$store.theme.cycle()" class="flex w-full items-center gap-2.5 rounded-md px-2.5 py-1.5 text-left text-mute hover:bg-raised hover:text-ink">
            <x-icon name="theme" />
            <span class="flex-1">Theme</span>
            <span class="text-xs text-faint" x-text="$store.theme.mode"></span>
        </button>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="flex w-full items-center gap-2.5 rounded-md px-2.5 py-1.5 text-left text-mute hover:bg-raised hover:text-ink">
                <x-icon name="logout" /> {{ __('Log out') }}
            </button>
        </form>
    </div>
</div>
