@props(['lead' => 'Semua tim bekerja di satu platform yang sama dan saling terintegrasi.'])
<div class="auth-panel relative overflow-hidden bg-brand-900 px-5 pb-7 pt-10 text-white lg:hidden">
    <div class="relative flex items-center gap-3">
        <img src="{{ asset('images/logos/bgt.png') }}" alt="Logo Bina Group" class="size-12 rounded-xl bg-white object-contain p-1">
        <div class="leading-tight">
            <h1 class="text-xl font-bold tracking-wide">BINAGROUP</h1>
            <p class="text-xs text-brand-mute">Service is Our Priority</p>
        </div>
    </div>
    <p class="relative mt-5 max-w-xs text-[15px] leading-relaxed text-brand-text">{{ $lead }}</p>
</div>
