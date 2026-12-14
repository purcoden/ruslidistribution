{{-- Dialog bergaya iOS: konfirmasi -> loading -> berhasil/gagal. Dikendalikan oleh resources/js/dialog.js. --}}
<div data-crm-dialog x-data x-cloak
     x-show="$store.dialog.kind" x-transition.opacity.duration.150ms
     class="fixed inset-0 z-[100] flex items-center justify-center bg-black/40 p-4"
     style="font-family:-apple-system,BlinkMacSystemFont,'SF Pro Text','Segoe UI',system-ui,sans-serif">

    {{-- Konfirmasi --}}
    <div x-show="$store.dialog.kind === 'confirm'" role="alertdialog" aria-modal="true" aria-labelledby="dlg-title" aria-describedby="dlg-message"
         x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="scale-110 opacity-0" x-transition:enter-end="scale-100 opacity-100"
         class="w-[270px] overflow-hidden rounded-[14px] bg-[rgba(249,249,249,0.94)] text-center shadow-2xl backdrop-blur-xl">
        <div class="px-4 pb-4 pt-5">
            <h2 id="dlg-title" class="text-[17px] font-semibold leading-[22px] text-black" x-text="$store.dialog.title"></h2>
            <p id="dlg-message" class="mt-1 text-[13px] leading-[18px] text-[#3c3c43]" x-text="$store.dialog.message"></p>
        </div>
        <div class="grid grid-cols-2 border-t-[0.5px] border-[#3c3c43]/30">
            <button type="button" data-dialog-button @click="$store.dialog.answer(false)"
                    class="h-11 border-r-[0.5px] border-[#3c3c43]/30 text-[17px] text-[#007aff] active:bg-black/10" x-text="$store.dialog.cancelText"></button>
            <button type="button" data-dialog-button data-dialog-primary @click="$store.dialog.answer(true)"
                    class="h-11 text-[17px] font-semibold active:bg-black/10" :class="$store.dialog.destructive ? 'text-[#ff3b30]' : 'text-[#007aff]'" x-text="$store.dialog.confirmText"></button>
        </div>
    </div>

    {{-- Loading --}}
    <div x-show="$store.dialog.kind === 'loading'" role="status" aria-live="polite"
         x-transition:enter="transition duration-150 ease-out" x-transition:enter-start="scale-90 opacity-0" x-transition:enter-end="scale-100 opacity-100"
         class="flex min-h-[110px] min-w-[120px] max-w-[220px] flex-col items-center justify-center gap-3 rounded-[14px] bg-[rgba(28,28,30,0.86)] px-5 py-5 text-white shadow-2xl backdrop-blur-xl">
        <div class="ios-spinner relative size-[34px]" aria-hidden="true">
            @for ($i = 0; $i < 12; $i++)<span style="transform:rotate({{ $i * 30 }}deg);animation-delay:{{ round(-1 + $i / 12, 3) }}s"></span>@endfor
        </div>
        <p class="text-center text-[13px] leading-[18px]" x-text="$store.dialog.title"></p>
    </div>

    {{-- Hasil --}}
    <div x-show="$store.dialog.kind === 'result'" role="alertdialog" aria-modal="true" aria-labelledby="dlg-result-title" aria-describedby="dlg-result-message"
         x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="scale-110 opacity-0" x-transition:enter-end="scale-100 opacity-100"
         class="w-[270px] overflow-hidden rounded-[14px] bg-[rgba(249,249,249,0.94)] text-center shadow-2xl backdrop-blur-xl">
        <div class="px-4 pb-4 pt-5">
            <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-full text-white" :class="$store.dialog.ok ? 'bg-[#34c759]' : 'bg-[#ff3b30]'" aria-hidden="true">
                <svg x-show="$store.dialog.ok" class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                <svg x-show="!$store.dialog.ok" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </div>
            <h2 id="dlg-result-title" class="text-[17px] font-semibold leading-[22px] text-black" x-text="$store.dialog.title"></h2>
            <p id="dlg-result-message" class="mt-1 text-[13px] leading-[18px] text-[#3c3c43]" x-text="$store.dialog.message"></p>
            <ul x-show="$store.dialog.lines.length" class="mt-2 max-h-40 list-none space-y-1 overflow-y-auto text-left text-[13px] leading-[18px] text-[#3c3c43]">
                <template x-for="line in $store.dialog.lines" :key="line"><li class="rounded-lg bg-black/5 px-2.5 py-1.5" x-text="line"></li></template>
            </ul>
        </div>
        <div class="border-t-[0.5px] border-[#3c3c43]/30">
            <button type="button" data-dialog-button data-dialog-primary @click="$store.dialog.dismiss()" class="h-11 w-full text-[17px] font-semibold text-[#007aff] active:bg-black/10">OK</button>
        </div>
    </div>
</div>
