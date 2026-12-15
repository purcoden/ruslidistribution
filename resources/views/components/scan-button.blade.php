{{--
    Camera scan button. Emits a `scanned` event (detail = code) that bubbles to the parent component.
    label: accessible name. Add class to size it.
--}}
@props(['label' => 'Scan barcode with the camera'])
<div x-data="scanner" {{ $attributes->only('class')->merge(['class' => 'shrink-0']) }} @keydown.escape.window="open && stop()">
    <button type="button" @click="start()" class="flex size-11 items-center justify-center rounded-lg border border-line bg-white text-ink hover:bg-canvas" aria-label="{{ $label }}" title="{{ $label }}">
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8V5a1 1 0 011-1h3M16 4h3a1 1 0 011 1v3M20 16v3a1 1 0 01-1 1h-3M8 20H5a1 1 0 01-1-1v-3M8 8v8M11 8v8M14 8v8M17 8v8"/></svg>
    </button>
    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-[70] flex flex-col bg-black" role="dialog" aria-modal="true" aria-label="Scan a barcode">
            <div class="flex items-center justify-between px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))] text-white">
                <p class="text-sm font-semibold">Point the camera at the barcode</p>
                <button type="button" @click="stop()" class="flex size-11 items-center justify-center rounded-full bg-white/15" aria-label="Close camera">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div class="relative flex-1 overflow-hidden">
                <video x-ref="video" class="absolute inset-0 size-full object-cover" playsinline muted></video>
                <div class="pointer-events-none absolute inset-x-8 top-1/2 h-40 -translate-y-1/2 rounded-2xl border-2 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,0.35)]"></div>
                <p x-show="error" x-text="error" class="absolute inset-x-4 bottom-8 rounded-xl bg-white p-4 text-sm text-ink"></p>
            </div>
        </div>
    </template>
</div>
