@props(['tone' => 'neutral'])
@php
    // One colour per meaning, everywhere in the app.
    [$pill, $dot] = match ($tone) {
        'success' => ['bg-emerald-50 text-emerald-800', 'bg-emerald-500'],
        'danger' => ['bg-red-50 text-red-700', 'bg-red-500'],
        'warning' => ['bg-amber-50 text-amber-800', 'bg-amber-500'],
        'info' => ['bg-brand-50 text-brand-700', 'bg-brand-500'],
        default => ['bg-canvas text-ink/70', 'bg-ink/40'],
    };
@endphp
<span {{ $attributes->class(['inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-semibold', $pill]) }}><span class="size-1.5 rounded-full {{ $dot }}" aria-hidden="true"></span>{{ $slot }}</span>
