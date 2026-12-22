@props(['lead' => 'Sign in to manage every business in the group.'])
<div class="auth-panel relative overflow-hidden bg-brand-900 px-5 pb-7 pt-10 text-white lg:hidden">
    <div class="relative flex items-center gap-3">
        <img src="{{ \App\Support\BrandAsset::url(config('group.logo')) }}" alt="" class="size-12 shrink-0 rounded-xl bg-white object-contain p-1">
        <div class="min-w-0">
            <h1 class="sr-only">{{ config('group.name') }}</h1>
            <img src="{{ \App\Support\BrandAsset::url('images/brand/rusli-wordmark-white.png') }}" alt="" class="h-10 w-auto max-w-full">
        </div>
    </div>
    <p class="relative mt-5 max-w-xs text-[15px] leading-relaxed text-brand-text">{{ $lead }}</p>
</div>
