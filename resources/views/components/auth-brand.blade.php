{{-- Panel merek halaman masuk (layar lebar). Layar kecil memakai x-auth-brand-mobile. --}}
@php($companies = \App\Modules\Organization\Models\Company::query()->where('active', true)->orderBy('id')->get(['name', 'logo_path']))
<section class="auth-panel relative hidden flex-col justify-between gap-10 overflow-hidden bg-brand-900 p-10 text-white lg:flex lg:w-3/5 xl:p-14" aria-hidden="true">
    <picture class="pointer-events-none absolute inset-0">
        <source srcset="{{ asset('images/auth/login-bg.webp') }}" type="image/webp">
        <img src="{{ asset('images/auth/login-bg.jpg') }}" alt="" class="h-full w-full object-cover" loading="eager" decoding="async" fetchpriority="high">
    </picture>
    <div class="auth-panel-overlay pointer-events-none absolute inset-0"></div>

    <div class="relative z-10 flex items-center gap-4">
        <img src="{{ asset(config('group.logo')) }}" alt="" class="size-14 rounded-xl bg-white object-contain p-1">
        <img src="{{ asset('images/brand/rusli-wordmark-white.png') }}" alt="" class="h-12 w-auto">
    </div>

    <div class="relative z-10 max-w-lg">
        <h2 class="text-3xl font-bold leading-tight tracking-tight xl:text-4xl">Satu sistem untuk seluruh bisnis {{ config('group.short_name') }}.</h2>
        <p class="mt-4 text-[15px] leading-relaxed text-brand-text">Impor dan ekspor, ritel, makanan, dan furnitur dikelola dari satu platform yang terintegrasi.</p>
    </div>

    @if ($companies->isNotEmpty())
        <div class="relative z-10 flex flex-col gap-3 border-t border-white/10 pt-5">
            <span class="text-[11px] uppercase tracking-wider text-brand-mute">Unit usaha</span>
            <ul class="flex flex-wrap items-center gap-3">
                @foreach ($companies as $company)
                    <li><img src="{{ asset($company->logo_path) }}" alt="{{ $company->name }}" class="h-20 w-auto rounded-xl shadow-lg"></li>
                @endforeach
            </ul>
        </div>
    @endif
</section>
