@props(['name'])
@php
    $paths = [
        'reports' => '<path d="M3 13V8M8 13V3M13 13V6"/>',
        'entries' => '<path d="M8 3v6M5 6h6M5 12h6"/>',
        'devices' => '<rect x="2.5" y="3.5" width="11" height="7.5" rx="1.2"/><path d="M1.5 13.5h13"/>',
        'users' => '<circle cx="6" cy="5.5" r="2.2"/><path d="M2 13c0-2.2 1.8-3.5 4-3.5s4 1.3 4 3.5M11 4.2a2 2 0 0 1 0 3.6M11.5 9.6c1.6.3 2.5 1.4 2.5 3.4"/>',
        'clients' => '<path d="M3 13.5V3.5h6.5v10M9.5 6.5H13v7M5.5 6h2M5.5 8.5h2M5.5 11h2"/>',
        'projects' => '<path d="M2 4.5c0-.6.4-1 1-1h3l1.3 1.5H13c.6 0 1 .4 1 1v6c0 .6-.4 1-1 1H3c-.6 0-1-.4-1-1z"/>',
        'profile' => '<circle cx="8" cy="5.5" r="2.5"/><path d="M3 13.5c0-2.4 2.2-4 5-4s5 1.6 5 4"/>',
        'logout' => '<path d="M6.5 3H4a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h2.5M10 5l3 3-3 3M13 8H6.5"/>',
        'theme' => '<circle cx="8" cy="8" r="5"/><path d="M8 3v10" /><path d="M8 3a5 5 0 0 1 0 10z" fill="currentColor"/>',
        'menu' => '<path d="M2.5 4.5h11M2.5 8h11M2.5 11.5h11"/>',
        'download' => '<path d="M8 2.5v8M5 7.5l3 3 3-3M3 13h10"/>',
        'close' => '<path d="M4 4l8 8M12 4l-8 8"/>',
    ];
@endphp
<svg {{ $attributes->class(['h-4 w-4 shrink-0']) }} viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $paths[$name] ?? '' !!}</svg>
