{{--
    Card list for screens below 1024px, with "Load more" when $paginator has more pages.
    everywhere: the list also shows on wide screens (with page links there instead of Load more).
--}}
@props(['id', 'paginator' => null, 'label' => null, 'everywhere' => false])
@php($next = $paginator?->hasMorePages() ? $paginator->nextPageUrl() : null)
<div x-data="cardList" data-next="{{ $next }}" {{ $attributes->class(['lg:hidden' => ! $everywhere]) }}>
    <ul id="{{ $id }}" x-ref="list" class="divide-y divide-line" @if ($label) aria-label="{{ $label }}" @endif>{{ $slot }}</ul>
    @if ($next)
        <div x-show="next" class="border-t border-line p-3 lg:hidden">
            <button type="button" @click="more()" :disabled="loading" class="flex min-h-11 w-full items-center justify-center rounded-lg border border-line bg-white text-sm font-semibold disabled:opacity-60">
                <span x-text="loading ? 'Loading…' : 'Load more'">Load more</span>
            </button>
        </div>
    @endif
</div>
