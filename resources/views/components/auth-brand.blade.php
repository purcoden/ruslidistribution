{{-- Sign-in brand panel (wide screens). Small screens use x-auth-brand-mobile. --}}
@php($companies = \App\Modules\Organization\Models\Company::query()->where('active', true)->orderBy('id')->get(['name', 'logo_path']))
<section class="auth-panel relative hidden flex-col justify-between gap-10 overflow-hidden bg-brand-900 p-10 text-white lg:flex lg:w-3/5 xl:p-14" aria-hidden="true">
    <picture class="pointer-events-none absolute inset-0">
        <source srcset="{{ asset('images/auth/login-bg.webp') }}" type="image/webp">
        <img src="{{ asset('images/auth/login-bg.jpg') }}" alt="" class="h-full w-full object-cover" loading="eager" decoding="async" fetchpriority="high">
    </picture>
    <div class="auth-panel-overlay pointer-events-none absolute inset-0"></div>

    <div class="relative z-10 flex items-center gap-4">
        <img src="{{ \App\Support\BrandAsset::url(config('group.logo')) }}" alt="" class="size-14 rounded-xl bg-white object-contain p-1">
        <img src="{{ \App\Support\BrandAsset::url('images/brand/rusli-wordmark-white.png') }}" alt="" class="h-12 w-auto">
    </div>

    <div class="relative z-10 max-w-lg">
        <h2 class="text-3xl font-bold leading-tight tracking-tight xl:text-4xl">One system for every {{ config('group.short_name') }} business.</h2>
        <p class="mt-4 text-[15px] leading-relaxed text-brand-text">Imports and exports, retail, food and furniture, managed from one integrated platform.</p>
    </div>

    @if ($companies->isNotEmpty())
        <div class="relative z-10 flex flex-col gap-3 border-t border-white/10 pt-5">
            <span class="text-[11px] uppercase tracking-wider text-brand-mute">Our businesses</span>
            <ul class="flex flex-wrap items-center gap-3">
                @foreach ($companies as $company)
                    <li><img src="{{ \App\Support\BrandAsset::url($company->logo_path) }}" alt="{{ $company->name }}" class="h-28 w-auto rounded-2xl shadow-lg"></li>
                @endforeach
            </ul>
        </div>
    @endif
</section>
