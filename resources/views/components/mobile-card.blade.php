{{--
    renderMobileCard: the one list item used on screens below 1024px (docs/specs/README.md).
    Tap the card to open it. At most one visible action ($actions); the rest go in the ⋯ sheet ($more).
    Lists loaded later (Load more) render this same component, so they look the same.
--}}
@props(['href' => null, 'title', 'subtitle' => null, 'meta' => [], 'status' => null, 'tone' => 'neutral', 'figure' => null, 'figureLabel' => null])
@php
    $meta = array_values(array_filter(is_array($meta) ? $meta : [$meta], 'filled'));
    $tag = $href ? 'a' : 'div';
    // Only a ⋯ menu: put it in the top corner rather than on a row of its own.
    $corner = isset($more) && ! isset($actions);
@endphp
<li {{ $attributes->class(['px-4 py-3.5', 'relative' => $corner]) }}>
    <{{ $tag }} @if ($href) href="{{ $href }}" @endif @class(['flex gap-3', '-m-2 rounded-lg p-2 active:bg-canvas' => $href, 'pr-11' => $corner])>
        @isset($media)<div class="shrink-0">{{ $media }}</div>@endisset
        <div class="min-w-0 flex-1">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0 leading-snug">
                    <p class="truncate font-semibold">{{ $title }}</p>
                    @if (filled($subtitle))<p class="truncate text-[13px] text-muted">{{ $subtitle }}</p>@endif
                </div>
                @if (filled($status))<x-status :tone="$tone">{{ $status }}</x-status>@endif
            </div>
            {{ $slot }}
            @if ($meta)<p class="mt-1 text-[13px] text-muted">{{ implode(' · ', $meta) }}</p>@endif
            @if (filled($figure))
                <p class="mt-1 text-right leading-tight">
                    <span class="text-base font-bold tabular-nums">{{ $figure }}</span>
                    @if ($figureLabel)<span class="block text-[11px] text-muted">{{ $figureLabel }}</span>@endif
                </p>
            @endif
        </div>
    </{{ $tag }}>
    @if ($corner)
        <x-action-sheet class="absolute right-1.5 top-2" :title="$title">{{ $more }}</x-action-sheet>
    @elseif (isset($actions))
        <div class="mt-2.5 flex items-center gap-2">
            {{ $actions }}
            @isset($more)<x-action-sheet class="ml-auto" :title="$title">{{ $more }}</x-action-sheet>@endisset
        </div>
    @endif
</li>
