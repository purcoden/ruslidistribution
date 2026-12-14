{{-- iOS-style action sheet behind a ⋯ button. Items: <x-action-sheet.item href="…"> or inside a <form>. --}}
@props(['title' => null, 'label' => 'More actions'])
<div x-data="sheet" @keydown.escape.window="hide()" {{ $attributes }}>
    <button type="button" @click="show($event)" :aria-expanded="open" aria-haspopup="dialog"
            class="flex size-11 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-ink"
            aria-label="{{ $label }}{{ $title ? ': '.$title : '' }}">
        <svg class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="19" cy="12" r="1.9"/></svg>
    </button>
    <div x-show="open" x-cloak x-transition.opacity.duration.150ms @click.self="hide()" @submit="hide()"
         class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 px-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:items-center" role="dialog" aria-modal="true" aria-label="{{ $title ?? $label }}">
        <div x-ref="panel" x-show="open" x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-6 opacity-0" class="w-full max-w-sm">
            <div class="overflow-hidden rounded-2xl bg-white">
                @if ($title)<p class="border-b border-line px-4 py-3 text-center text-[13px] text-muted">{{ $title }}</p>@endif
                <div class="flex flex-col divide-y divide-line">{{ $slot }}</div>
            </div>
            <button type="button" @click="hide()" class="mt-2 flex min-h-14 w-full items-center justify-center rounded-2xl bg-white text-base font-semibold text-brand-600">Cancel</button>
        </div>
    </div>
</div>
