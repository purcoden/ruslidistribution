@php
    // [label, permission, route, active route pattern, icon]
    $menu = collect([
        ['Dashboard', 'dashboard.view', 'dashboard', 'dashboard', 'M4 13h6V4H4zM14 20h6v-9h-6zM4 20h6v-3H4zM14 7h6V4h-6z'],
        ['Products', 'products.view', 'products.index', ['products.*', 'categories.*', 'brands.*'], 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8'],
        ['Stock', 'stock.view', 'stock.index', 'stock.*', 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10M7.5 5l9 4'],
        ['Sales', 'orders.view', 'sales.orders.index', 'sales.*', 'M3 4h2l2.4 11h10.2l2-8H6.2M10 20a1 1 0 100-2 1 1 0 000 2zM17 20a1 1 0 100-2 1 1 0 000 2z'],
        ['POS', 'pos.view', 'pos.index', 'pos.*', 'M4 5h16v10H4zM8 19h8M12 15v4M7 9h4'],
        ['Purchasing', 'purchasing.view', 'purchasing.orders.index', 'purchasing.*', 'M6 3h9l3 3v15H6zM15 3v3h3M9 10h6M9 14h6M9 18h3'],
        ['Labels', 'labels.view', 'labels.print', 'labels.*', 'M3 12V4h8l9 9-8 8zM7.5 8.5v.01'],
        ['Suppliers', 'suppliers.view', 'suppliers.index', 'suppliers.*', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7.5 19a1.5 1.5 0 100-3 1.5 1.5 0 000 3zM17.5 19a1.5 1.5 0 100-3 1.5 1.5 0 000 3z'],
        ['Customers', 'customers.view', 'customers.index', 'customers.*', 'M16 20v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1M9.5 11a4 4 0 100-8 4 4 0 000 8zM21 20v-1a4 4 0 00-3-3.9M16 3.1a4 4 0 010 7.8'],
        ['Companies', 'companies.view', 'companies.index', 'companies.*', 'M3 21h18M5 21V5h8v16M13 9h6v12M8 9v.01M8 13v.01M8 17v.01M16 13v.01M16 17v.01'],
        ['Users & Roles', 'users.view', 'users.index', ['users.*', 'roles.*'], 'M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6zM9 12l2 2 4-4'],
        ['Activity log', 'activity.view', 'activity.index', 'activity.*', 'M12 8v4l3 2M3.05 11a9 9 0 11.5 4M3 4v5h5'],
        ['Settings', 'companies.view', 'settings.company', 'settings.*', 'M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4'],
    ])->filter(fn ($item) => auth()->user()->can($item[1]))->values();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.head', ['title' => trim($__env->yieldContent('title', 'Dashboard'))])
</head>
<body class="min-h-screen">
<div x-data="{ menu: false }" class="min-h-screen lg:grid lg:grid-cols-[240px_1fr]">

    {{-- Small-screen top bar --}}
    <header class="sticky top-0 z-30 flex h-14 items-center gap-2 border-b border-line bg-white px-3 pt-[env(safe-area-inset-top)] lg:hidden">
        <button type="button" class="flex size-11 items-center justify-center rounded-lg text-ink hover:bg-canvas" @click="menu = true" aria-label="Open menu">
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
        <img src="{{ \App\Support\BrandAsset::url($activeCompany->logo_path) }}" alt="" class="h-10 w-[30px] shrink-0 object-contain">
        <span class="min-w-0 flex-1 truncate text-sm font-semibold">{{ $activeCompany->name }}</span>
        <x-bell :unread="$unreadNotifications" />
        <span class="flex size-9 items-center justify-center rounded-full bg-brand-100 text-[13px] font-bold text-brand-700" aria-hidden="true">{{ $initials }}</span>
    </header>

    <div x-show="menu" x-cloak class="fixed inset-0 z-40 bg-black/40 lg:hidden" @click="menu = false"></div>

    <aside
        class="fixed inset-y-0 left-0 z-50 flex w-[240px] -translate-x-full flex-col gap-4 overflow-y-auto bg-brand-900 px-4 py-5 text-brand-text transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
        :class="{ 'translate-x-0': menu }"
        aria-label="Main navigation">

        <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 px-1">
            <img src="{{ \App\Support\BrandAsset::url(config('group.logo')) }}" alt="" class="size-10 shrink-0 rounded-[10px] bg-white object-contain p-[3px]">
            <span class="flex min-w-0 flex-col leading-tight">
                <span class="text-[14px] font-bold text-white">{{ config('group.short_name') }}</span>
                <span class="text-[11px] uppercase tracking-wider text-brand-mute">{{ config('group.tagline') }}</span>
            </span>
        </a>

        {{-- Company switcher --}}
        <div x-data="{ open: false }" class="relative">
            <button type="button" @click="open = !open" :aria-expanded="open" aria-label="Switch company"
                    class="flex min-h-[56px] w-full items-center gap-2.5 rounded-[10px] border border-brand-750 bg-brand-800 px-2.5 py-1.5 text-left text-white">
                <img src="{{ \App\Support\BrandAsset::url($activeCompany->logo_path) }}" alt="" class="h-11 w-[33px] shrink-0 object-contain">
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="text-[11px] text-brand-mute">Current company</span>
                    <span class="truncate text-[13px] font-semibold leading-tight">{{ $activeCompany->name }}</span>
                </span>
                @if ($userCompanies->count() > 1)
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 10l5 5 5-5"/></svg>
                @endif
            </button>

            @if ($userCompanies->count() > 1)
                <div x-show="open" x-cloak @click.outside="open = false" class="absolute inset-x-0 top-full z-10 mt-1 rounded-[10px] bg-white p-1 text-ink shadow-lg">
                    @foreach ($userCompanies as $company)
                        <form method="POST" action="{{ route('company.switch') }}" data-confirm-title="Switch to {{ $company->name }}?" data-confirm-message="Your role and permissions will follow this company." data-confirm-ok="Switch" data-loading-text="Switching company…">
                            @csrf
                            <input type="hidden" name="company_id" value="{{ $company->id }}">
                            <button type="submit" class="flex min-h-11 w-full items-center gap-2.5 rounded-lg px-2 text-left text-[13px] hover:bg-brand-50 {{ $company->is($activeCompany) ? 'bg-brand-50 font-semibold' : '' }}">
                                <img src="{{ \App\Support\BrandAsset::url($company->logo_path) }}" alt="" class="h-10 w-[30px] shrink-0 object-contain">
                                <span class="flex-1">{{ $company->name }}</span>
                                @if ($company->is($activeCompany))<svg class="size-4 text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>@endif
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>

        <nav class="flex flex-col gap-1" aria-label="Menu">
            @foreach ($menu as [$label, , $route, $match, $icon])
                @php($on = request()->routeIs($match))
                <a href="{{ route($route) }}"
                   @class(['flex min-h-11 items-center gap-2.5 rounded-lg px-2.5 text-[13px]', 'bg-brand-800 font-semibold text-white' => $on, 'font-medium text-brand-text hover:bg-white/10' => ! $on])
                   @if ($on) aria-current="page" @endif>
                    <svg class="size-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                    <span class="flex-1 leading-tight">{{ $label }}</span>
                </a>
            @endforeach
        </nav>

        {{-- Account links, small-screen drawer only (desktop has them in the user card) --}}
        <div class="mt-auto flex flex-col gap-1 border-t border-brand-750 pt-3 lg:hidden">
            <div class="px-2.5 text-[12px] text-brand-mute">{{ auth()->user()->name }} · {{ $roleName }}</div>
            <div x-data="pwaInstall" x-show="canInstall || ios" x-cloak>
                <button type="button" x-show="canInstall" @click="install()" class="flex min-h-11 w-full items-center rounded-lg px-2.5 text-[13px] font-medium text-brand-text hover:bg-white/10">Install app</button>
                <p x-show="ios" class="px-2.5 py-2 text-xs text-brand-mute">iPhone: tap Share, then “Add to Home Screen”.</p>
            </div>
            <a href="{{ route('account.security') }}" class="flex min-h-11 items-center rounded-lg px-2.5 text-[13px] font-medium text-brand-text hover:bg-white/10">Account security</a>
            <form method="POST" action="{{ route('logout') }}" data-dialog="confirm" data-confirm-title="Sign out?" data-confirm-message="You'll need to sign in again to use the app." data-confirm-ok="Sign out" data-danger data-loading-text="Signing out…">@csrf<button type="submit" class="flex min-h-11 w-full items-center rounded-lg px-2.5 text-[13px] font-medium text-brand-text hover:bg-white/10">Sign out</button></form>
        </div>
    </aside>

    <div class="flex min-h-screen min-w-0 flex-col">
        <main class="flex-1 px-4 pb-10 pt-5 sm:px-8">
            {{-- Desktop top row: current company on the left, user card on the right --}}
            <div class="mb-4 hidden items-center justify-between gap-2 lg:flex">
                <div class="flex items-center gap-2.5">
                    <img src="{{ \App\Support\BrandAsset::url($activeCompany->logo_path) }}" alt="" class="h-12 w-9 shrink-0 object-contain">
                    <div class="flex flex-col leading-tight">
                        <span class="text-[15px] font-bold text-ink">{{ $activeCompany->name }}</span>
                        <span class="text-[11px] text-muted">{{ config('group.name') }}</span>
                    </div>
                </div>
                <div class="flex items-center gap-1">
                <x-bell :unread="$unreadNotifications" />
                <div x-data="{ open: false }" @keydown.escape.window="open = false" class="relative">
                    <button type="button" @click="open = !open" :aria-expanded="open" class="flex min-h-11 items-center gap-2.5 rounded-xl px-2 text-left hover:bg-white">
                        <span class="flex size-9 items-center justify-center rounded-full bg-brand-100 text-[13px] font-bold text-brand-700">{{ $initials }}</span>
                        <span class="flex flex-col leading-tight"><span class="text-[13px] font-semibold">{{ auth()->user()->name }}</span><span class="text-[11px] text-muted">{{ $roleName }}</span></span>
                    </button>
                    <div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 top-full z-50 mt-1 w-56 rounded-xl border border-line bg-white p-1 shadow-lg">
                        <div class="px-3 py-2 text-xs text-muted">{{ auth()->user()->email }}</div>
                        <div x-data="pwaInstall" x-show="canInstall || ios" x-cloak>
                            <button type="button" x-show="canInstall" @click="install()" class="flex min-h-11 w-full items-center rounded-lg px-3 text-sm hover:bg-canvas">Install app</button>
                            <p x-show="ios" class="px-3 py-2 text-xs text-muted">iPhone: tap Share, then “Add to Home Screen”.</p>
                        </div>
                        <a href="{{ route('account.security') }}" class="flex min-h-11 items-center rounded-lg px-3 text-sm hover:bg-canvas">Account security</a>
                        <form method="POST" action="{{ route('logout') }}" data-dialog="confirm" data-confirm-title="Sign out?" data-confirm-message="You'll need to sign in again to use the app." data-confirm-ok="Sign out" data-danger data-loading-text="Signing out…">@csrf<button type="submit" class="flex min-h-11 w-full items-center rounded-lg px-3 text-sm text-red-700 hover:bg-canvas">Sign out</button></form>
                    </div>
                </div>
                </div>
            </div>

            <x-flash />
            @yield('content')
        </main>

        <footer class="border-t border-line px-4 py-4 sm:px-8">
            <x-copyright class="lg:text-left" />
        </footer>
    </div>
</div>
<x-ios-alert />
</body>
</html>
