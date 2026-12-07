<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>@include('layouts.head', ['title' => isset($title) ? $title : null])</head>
    <body class="font-sans" x-data="{ nav: false }" @keydown.escape.window="nav = false">
        <aside class="fixed inset-y-0 left-0 z-40 w-56 -translate-x-full border-r border-line bg-side transition-transform duration-150 lg:translate-x-0"
               :class="{ 'translate-x-0': nav }">
            @include('layouts.navigation')
        </aside>
        <div x-show="nav" x-cloak class="fixed inset-0 z-30 bg-black/50 lg:hidden" @click="nav = false"></div>

        <div class="min-h-screen lg:pl-56">
            <header class="sticky top-0 z-20 flex h-12 items-center gap-3 border-b border-line bg-canvas/90 px-4 backdrop-blur lg:px-6">
                <button type="button" class="btn btn-quiet -ml-2 px-2 lg:hidden" @click="nav = true" aria-label="Open menu"><x-icon name="menu" /></button>
                <div class="min-w-0 flex-1 truncate text-lg font-semibold">{{ $header ?? '' }}</div>
                @isset($actions){{ $actions }}@endisset
            </header>

            <main class="px-4 py-5 lg:px-6">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
