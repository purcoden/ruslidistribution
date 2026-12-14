@php
    // [label, izin, rute, pola rute aktif, ikon]
    $menu = collect([
        ['Dashboard', 'dashboard.view', 'dashboard', 'dashboard', 'M4 13h6V4H4zM14 20h6v-9h-6zM4 20h6v-3H4zM14 7h6V4h-6z'],
        ['Perusahaan', 'companies.view', 'companies.index', 'companies.*', 'M3 21h18M5 21V5h8v16M13 9h6v12M8 9v.01M8 13v.01M8 17v.01M16 13v.01M16 17v.01'],
        ['Pengguna & Role', 'users.view', 'users.index', ['users.*', 'roles.*'], 'M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6zM9 12l2 2 4-4'],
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

    {{-- Bar atas layar kecil --}}
    <header class="sticky top-0 z-30 flex h-14 items-center gap-2 border-b border-line bg-white px-3 pt-[env(safe-area-inset-top)] lg:hidden">
        <button type="button" class="flex size-11 items-center justify-center rounded-lg text-ink hover:bg-canvas" @click="menu = true" aria-label="Buka menu">
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
        <img src="{{ asset($activeCompany->logo_path) }}" alt="" class="size-8 shrink-0 rounded-md object-contain">
        <span class="min-w-0 flex-1 truncate text-sm font-semibold">{{ $activeCompany->name }}</span>
        <span class="flex size-9 items-center justify-center rounded-full bg-brand-100 text-[13px] font-bold text-brand-700" aria-hidden="true">{{ $initials }}</span>
    </header>

    <div x-show="menu" x-cloak class="fixed inset-0 z-40 bg-black/40 lg:hidden" @click="menu = false"></div>

    <aside
        class="fixed inset-y-0 left-0 z-50 flex w-[240px] -translate-x-full flex-col gap-4 overflow-y-auto bg-brand-900 px-4 py-5 text-brand-text transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
        :class="{ 'translate-x-0': menu }"
        aria-label="Navigasi utama">

        <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 px-1">
            <img src="{{ asset(config('group.logo')) }}" alt="" class="size-10 shrink-0 rounded-[10px] bg-white object-contain p-[3px]">
            <span class="flex min-w-0 flex-col leading-tight">
                <span class="text-[14px] font-bold text-white">{{ config('group.short_name') }}</span>
                <span class="text-[11px] uppercase tracking-wider text-brand-mute">{{ config('group.tagline') }}</span>
            </span>
        </a>

        {{-- Pemilih perusahaan --}}
        <div x-data="{ open: false }" class="relative">
            <button type="button" @click="open = !open" :aria-expanded="open" aria-label="Ganti perusahaan"
                    class="flex min-h-[56px] w-full items-center gap-2.5 rounded-[10px] border border-brand-750 bg-brand-800 px-2.5 py-1.5 text-left text-white">
                <img src="{{ asset($activeCompany->logo_path) }}" alt="" class="size-9 shrink-0 rounded-md bg-white object-contain">
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="text-[11px] text-brand-mute">Perusahaan aktif</span>
                    <span class="truncate text-[13px] font-semibold leading-tight">{{ $activeCompany->name }}</span>
                </span>
                @if ($userCompanies->count() > 1)
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 10l5 5 5-5"/></svg>
                @endif
            </button>

            @if ($userCompanies->count() > 1)
                <div x-show="open" x-cloak @click.outside="open = false" class="absolute inset-x-0 top-full z-10 mt-1 rounded-[10px] bg-white p-1 text-ink shadow-lg">
                    @foreach ($userCompanies as $company)
                        <form method="POST" action="{{ route('company.switch') }}" data-confirm-title="Ganti ke {{ $company->name }}?" data-confirm-message="Role dan izin akan mengikuti perusahaan ini." data-confirm-ok="Ganti" data-loading-text="Mengganti perusahaan…">
                            @csrf
                            <input type="hidden" name="company_id" value="{{ $company->id }}">
                            <button type="submit" class="flex min-h-11 w-full items-center gap-2.5 rounded-lg px-2 text-left text-[13px] hover:bg-brand-50 {{ $company->is($activeCompany) ? 'bg-brand-50 font-semibold' : '' }}">
                                <img src="{{ asset($company->logo_path) }}" alt="" class="size-8 rounded object-contain">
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

        {{-- Akun, hanya di drawer layar kecil (di desktop ada di kartu pengguna) --}}
        <div class="mt-auto flex flex-col gap-1 border-t border-brand-750 pt-3 lg:hidden">
            <div class="px-2.5 text-[12px] text-brand-mute">{{ auth()->user()->name }} · {{ $roleName }}</div>
            <div x-data="pwaInstall" x-show="canInstall || ios" x-cloak>
                <button type="button" x-show="canInstall" @click="install()" class="flex min-h-11 w-full items-center rounded-lg px-2.5 text-[13px] font-medium text-brand-text hover:bg-white/10">Pasang aplikasi</button>
                <p x-show="ios" class="px-2.5 py-2 text-xs text-brand-mute">iPhone: ketuk Bagikan, lalu “Tambah ke Layar Utama”.</p>
            </div>
            <a href="{{ route('account.password.edit') }}" class="flex min-h-11 items-center rounded-lg px-2.5 text-[13px] font-medium text-brand-text hover:bg-white/10">Ganti kata sandi</a>
            <form method="POST" action="{{ route('logout') }}" data-dialog="confirm" data-confirm-title="Keluar dari akun?" data-confirm-message="Anda perlu masuk lagi untuk memakai aplikasi." data-confirm-ok="Keluar" data-danger data-loading-text="Keluar…">@csrf<button type="submit" class="flex min-h-11 w-full items-center rounded-lg px-2.5 text-[13px] font-medium text-brand-text hover:bg-white/10">Keluar</button></form>
        </div>
    </aside>

    <div class="flex min-h-screen min-w-0 flex-col">
        <main class="flex-1 px-4 pb-10 pt-5 sm:px-8">
            {{-- Baris atas desktop: perusahaan aktif di kiri, kartu pengguna di kanan --}}
            <div class="mb-4 hidden items-center justify-between gap-2 lg:flex">
                <div class="flex items-center gap-2.5">
                    <img src="{{ asset($activeCompany->logo_path) }}" alt="" class="size-10 rounded-lg border border-line bg-white object-contain">
                    <div class="flex flex-col leading-tight">
                        <span class="text-[15px] font-bold text-ink">{{ $activeCompany->name }}</span>
                        <span class="text-[11px] text-muted">{{ config('group.name') }}</span>
                    </div>
                </div>
                <div x-data="{ open: false }" @keydown.escape.window="open = false" class="relative">
                    <button type="button" @click="open = !open" :aria-expanded="open" class="flex min-h-11 items-center gap-2.5 rounded-xl px-2 text-left hover:bg-white">
                        <span class="flex size-9 items-center justify-center rounded-full bg-brand-100 text-[13px] font-bold text-brand-700">{{ $initials }}</span>
                        <span class="flex flex-col leading-tight"><span class="text-[13px] font-semibold">{{ auth()->user()->name }}</span><span class="text-[11px] text-muted">{{ $roleName }}</span></span>
                    </button>
                    <div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 top-full z-50 mt-1 w-56 rounded-xl border border-line bg-white p-1 shadow-lg">
                        <div class="px-3 py-2 text-xs text-muted">{{ auth()->user()->email }}</div>
                        <div x-data="pwaInstall" x-show="canInstall || ios" x-cloak>
                            <button type="button" x-show="canInstall" @click="install()" class="flex min-h-11 w-full items-center rounded-lg px-3 text-sm hover:bg-canvas">Pasang aplikasi</button>
                            <p x-show="ios" class="px-3 py-2 text-xs text-muted">iPhone: ketuk Bagikan, lalu “Tambah ke Layar Utama”.</p>
                        </div>
                        <a href="{{ route('account.password.edit') }}" class="flex min-h-11 items-center rounded-lg px-3 text-sm hover:bg-canvas">Ganti kata sandi</a>
                        <form method="POST" action="{{ route('logout') }}" data-dialog="confirm" data-confirm-title="Keluar dari akun?" data-confirm-message="Anda perlu masuk lagi untuk memakai aplikasi." data-confirm-ok="Keluar" data-danger data-loading-text="Keluar…">@csrf<button type="submit" class="flex min-h-11 w-full items-center rounded-lg px-3 text-sm text-red-700 hover:bg-canvas">Keluar</button></form>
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
<x-action-dialog />
</body>
</html>
