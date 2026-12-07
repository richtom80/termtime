<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>@include('layouts.head')</head>
    <body class="font-sans">
        <div class="flex min-h-screen flex-col items-center justify-center px-4 py-10">
            <a href="/" class="mb-6 flex items-center gap-2.5">
                <x-application-logo class="h-9 w-9" />
                <span class="font-mono text-lg font-medium tracking-tight">termtime</span>
            </a>
            <div class="card w-full max-w-sm p-6">
                {{ $slot }}
            </div>
            <p class="mt-5 text-xs text-faint">Time from the terminal, for the people who bill it.</p>
        </div>
    </body>
</html>
