{{--
    Filter bar. From 1024px: every field in one row (set the columns with lg:grid-cols-[…]).
    Smaller screens: the search box, a Filters button with the number in use, a chip per filter to remove it,
    and the other fields in a bottom sheet. $search: the search field. Slot: the other fields.
    $chips: [query key => label] for the filters in use, not counting the search.
--}}
@props(['clearUrl', 'chips' => [], 'searching' => false])
@php($count = count($chips))
<form method="GET" x-data="sheet" @keydown.escape.window="hide()" {{ $attributes->class('flex flex-col gap-3 lg:grid lg:items-end') }}>
    <div class="flex items-end gap-2 lg:contents">
        <div class="min-w-0 flex-1">{{ $search }}</div>
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">Search</button>
        <button type="button" @click="show($event)" :aria-expanded="open" class="flex h-11 shrink-0 items-center gap-2 rounded-lg border border-line bg-white px-3.5 text-sm font-semibold lg:hidden">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
            Filters
            @if ($count)<span class="flex size-5 items-center justify-center rounded-full bg-brand-600 text-[11px] font-bold text-white">{{ $count }}</span>@endif
        </button>
    </div>

    @if ($count)
        <div class="flex flex-wrap gap-2 lg:hidden">
            @foreach ($chips as $key => $label)
                <a href="{{ request()->fullUrlWithoutQuery([$key, 'page']) }}" class="flex min-h-9 items-center gap-1 rounded-full bg-brand-50 pl-3 pr-2 text-[13px] font-medium text-brand-800" aria-label="Remove filter: {{ $label }}">
                    {{ $label }}
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M7 7l10 10M17 7L7 17"/></svg>
                </a>
            @endforeach
        </div>
    @endif

    <div class="max-lg:fixed max-lg:inset-0 max-lg:z-50 max-lg:hidden max-lg:items-end max-lg:bg-black/40 lg:contents" :class="{ 'max-lg:flex!': open }"
         @click.self="hide()" :role="open ? 'dialog' : null" :aria-modal="open ? 'true' : null" aria-label="Filters">
        <div x-ref="panel" class="max-lg:max-h-[85dvh] max-lg:w-full max-lg:overflow-y-auto max-lg:rounded-t-2xl max-lg:bg-white max-lg:p-4 max-lg:pb-[max(1rem,env(safe-area-inset-bottom))] lg:contents">
            <div class="mb-2 flex items-center justify-between lg:hidden">
                <h2 class="text-base font-semibold">Filters</h2>
                <button type="button" @click="hide()" class="-mr-2 flex size-11 items-center justify-center rounded-lg text-muted" aria-label="Close filters">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div class="flex flex-col gap-3 lg:contents">{{ $slot }}</div>
            <div class="flex gap-2 max-lg:mt-5">
                <button type="submit" class="min-h-11 flex-1 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Apply</button>
                @if ($count || $searching)<a href="{{ $clearUrl }}" class="flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-muted hover:bg-canvas">Clear</a>@endif
            </div>
        </div>
    </div>
</form>
