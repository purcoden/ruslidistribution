@props(['lead' => 'Satu sistem untuk seluruh operasional Bina Group.'])
{{-- Panel merek halaman masuk. Layar lebar: kolom kiri penuh. Layar kecil: header ringkas di atas form. --}}
<section class="auth-panel relative hidden flex-col justify-between gap-10 overflow-hidden bg-brand-900 p-10 text-white lg:flex lg:w-3/5 xl:p-14" aria-hidden="true">
    <picture class="pointer-events-none absolute inset-0">
        <source srcset="{{ asset('images/auth/login-bg.webp') }}" type="image/webp">
        <img src="{{ asset('images/auth/login-bg.jpg') }}" alt="" class="h-full w-full object-cover" loading="eager" decoding="async" fetchpriority="high">
    </picture>
    <div class="auth-panel-overlay pointer-events-none absolute inset-0"></div>

    <div class="relative z-10 flex items-center gap-3">
        <img src="{{ asset('images/logos/bgt.png') }}" alt="" class="size-12 rounded-xl bg-white object-contain p-1">
        <div class="leading-tight">
            <p class="text-xl font-bold tracking-wide">BINAGROUP</p>
            <p class="text-[11px] text-brand-mute">Service is Our Priority</p>
        </div>
    </div>

    <div class="relative z-10 max-w-md">
        <h2 class="text-3xl font-bold leading-tight tracking-tight xl:text-4xl">Satu sistem untuk seluruh operasional Bina Group.</h2>
        <p class="mt-4 text-[15px] leading-relaxed text-brand-text">Semua tim bekerja di satu platform yang sama dan saling terintegrasi.</p>
    </div>

    <div class="relative z-10 flex items-center gap-4 border-t border-white/10 pt-5">
        <span class="text-[11px] uppercase tracking-wider text-brand-mute">Perusahaan</span>
        <div class="flex items-center gap-2.5">
            @foreach (['bgt', 'bnx', 'ttl'] as $logo)
                <img src="{{ asset('images/logos/'.$logo.'.png') }}" alt="" class="size-9 rounded-lg bg-white object-contain p-1">
            @endforeach
        </div>
    </div>
</section>
