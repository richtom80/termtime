@props(['active' => false, 'icon' => null])

@php
$classes = 'relative flex items-center gap-2.5 rounded-md px-2.5 py-1.5 transition-colors '
    . ($active ? 'bg-raised font-medium text-ink' : 'text-mute hover:bg-raised/70 hover:text-ink');
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if ($active) aria-current="page" @endif>
    @if ($active)<span class="absolute -left-2 top-1.5 bottom-1.5 w-0.5 rounded-full bg-prompt"></span>@endif
    @if ($icon)<x-icon :name="$icon" class="{{ $active ? 'text-prompt-ink' : '' }}" />@endif
    {{ $slot }}
</a>
