@php
    // [label, rute tujuan per izin, pola rute aktif, ikon, kunci badge]
    $nav = [
        ['Dashboard', ['dashboard.view' => 'dashboard'], 'dashboard', 'M4 13h6V4H4zM14 20h6v-9h-6zM4 20h6v-3H4zM14 7h6V4h-6z', null],
        ['Customer & PIC', ['customers.view' => 'customers.index'], ['customers.*', 'documents.*'], 'M4 20V6l8-3v17M12 9l8 2v9M3 20h18M8 9v.01M8 13v.01M8 17v.01M16 14v.01M16 17v.01', 'customers.index'],
        ['Leads & Pipeline', ['pipeline.view' => 'pipeline.index'], ['pipeline.*', 'opportunities.*'], 'M4 4h4v16H4zM10 4h4v10h-4zM16 4h4v13h-4z', null],
        ['Inbox Lead', ['lead_inbox.view' => 'leads.inbox'], 'leads.*', 'M4 13l2-8h12l2 8v6H4zM4 13h5l1 2h4l1-2h5', 'leads.inbox'],
        ['Rate Inquiry', ['rate_inquiries.view' => 'rate-inquiries.index'], 'rate-inquiries.*', 'M4 4h16v12H8l-4 4zM8 9h8M8 12h5', 'rate-inquiries.index'],
        ['Quotation', ['quotations.view' => 'quotations.index'], 'quotations.*', 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6', 'quotations.index'],
        ['Kunjungan Lapangan', ['visits.view' => 'visits.index'], ['visits.*', 'corrections.*'], 'M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z', 'visits.index'],
        ['Messenger', ['messenger.approve' => 'messenger.index', 'messenger.create' => 'messenger.index', 'messenger.update' => 'messenger.my'], 'messenger.*', 'M3 7h12v9H3zM15 10h4l2 3v3h-6M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z', null],
        ['Tiket IT', ['tickets.view' => 'tickets.index'], 'tickets.*', 'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.3-.7-.7-2.3z', 'tickets.index'],
        ['Campaign & Blast', ['campaigns.view' => 'campaigns.index'], 'campaigns.*', 'M21 3L3 10l7 3 3 7zM10 13l5-5', null],
        ['WhatsApp Inbox', ['wa_inbox.view' => 'wa-inbox.index', 'wa_numbers.view' => 'wa-numbers.index'], ['wa-inbox.*', 'wa-numbers.*'], 'M4 20l1.5-4.5A8 8 0 1112 20a8 8 0 01-3.6-.9z', 'wa-inbox.index'],
        ['Follow-up & Task', ['tasks.view' => 'tasks.index'], 'tasks.*', 'M4 4h16v16H4zM8 12l3 3 5-6', 'tasks.index'],
        ['Target & Analisis', ['targets.view' => 'targets.index', 'win_loss.view' => 'analytics.win-loss', 'retention.view' => 'retention.index', 'reports.view' => 'reports.index'], ['targets.*', 'analytics.*', 'retention.*', 'reports.*'], 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 16a4 4 0 100-8 4 4 0 000 8zM12 12v.01', null],
        ['Rekrutmen', ['recruitment.view' => 'recruitment.jobs.index'], 'recruitment.*', 'M16 11a4 4 0 100-8 4 4 0 000 8zM3 21v-1a6 6 0 016-6h2a6 6 0 016 6v1M19 8v6M22 11h-6', null],
        ['Perusahaan & Cabang', ['companies.view' => 'companies.index'], 'companies.*', 'M3 21h18M5 21V5h8v16M13 9h6v12M8 9v.01M8 13v.01M8 17v.01M16 13v.01M16 17v.01', null],
        ['Karyawan & Jabatan', ['users.view' => 'users.index'], ['users.*', 'roles.*'], 'M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6zM9 12l2 2 4-4', null],
        ['Konfigurasi', ['settings.view' => 'settings.currencies'], 'settings.*', 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 01-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 01-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 01-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 010-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 012.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 014 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 012.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 010 4h-.1a1.7 1.7 0 00-1.5 1z', null],
        ['Audit & Notifikasi', ['audit_logs.view' => 'audit.index', 'notifications.view' => 'notifications.index'], ['audit.*', 'activity.*', 'notifications.*'], 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2', null],
    ];

    $menu = collect($nav)->map(function ($row) {
        [$label, $targets, $match, $icon, $badgeKey] = $row;
        $route = collect($targets)->first(fn ($r, $perm) => auth()->user()->can($perm));

        return $route ? ['label' => $label, 'route' => $route, 'match' => $match, 'icon' => $icon, 'badge' => $badgeKey ? ($navBadges[$badgeKey] ?? 0) : 0] : null;
    })->filter()->values();

    $tabs = [
        ['Beranda', 'dashboard', 'dashboard', 'M4 11l8-7 8 7v9h-5v-6H9v6H4z', 'dashboard.view'],
        ['Pipeline', 'pipeline.index', ['pipeline.*', 'opportunities.*'], 'M4 4h4v16H4zM10 4h4v10h-4zM16 4h4v13h-4z', 'pipeline.view'],
        ['Follow-up dan Task', 'tasks.index', 'tasks.*', 'M4 4h16v16H4zM8 12l3 3 5-6', 'tasks.view'],
        ['Customer', 'customers.index', ['customers.*', 'documents.*'], 'M4 20V6l8-3v17M12 9l8 2v9M3 20h18M8 9v.01M8 13v.01M16 14v.01', 'customers.view'],
    ];
    $tabs = collect($tabs)->filter(fn ($t) => auth()->user()->can($t[4]))->values();

    // HRD murni (tanpa tab penjualan): tab bawah berisi menu Rekrutmen, tanpa tombol GPS tengah yang tidak relevan.
    $recruiterOnly = $tabs->isEmpty() && auth()->user()->can('recruitment.view');
    if ($recruiterOnly) {
        $tabs = collect([
            ['Lowongan', 'recruitment.jobs.index', 'recruitment.jobs.*', 'M4 8h16v11H4zM9 8V5h6v3M4 13h16', 'recruitment.view'],
            ['Pelamar', 'recruitment.applications.index', 'recruitment.applications.*', 'M16 11a4 4 0 100-8 4 4 0 000 8zM3 21v-1a6 6 0 016-6h2a6 6 0 016 6v1', 'recruitment.view'],
            ['Impor', 'recruitment.import', 'recruitment.import*', 'M12 16V4M7 9l5-5 5 5M4 20h16', 'recruitment.create'],
            ['Pengaturan', 'recruitment.settings', 'recruitment.settings*', 'M4 7h10M18 7h2M4 17h2M10 17h10M14 4v6M6 14v6', 'recruitment.view'],
        ])->filter(fn ($t) => auth()->user()->can($t[4]))->values();
    }
    $leftTabs = $tabs->take(2);
    $rightTabs = $tabs->slice(2);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · ERP BINAGROUP</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#0a3b1e">
    <meta name="application-name" content="ERP BINAGROUP">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="ERP Bina">
    <link rel="apple-touch-icon" href="/images/pwa/icon-180.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/images/pwa/icon-192.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
<div x-data="{ menu: false }" class="min-h-screen lg:grid lg:grid-cols-[232px_1fr]">

    {{-- Bar atas layar kecil --}}
    <header class="sticky top-0 z-30 {{ trim($__env->yieldContent('mobile_bar', 'flex')) }} h-14 items-center justify-between border-b border-line bg-white px-3 pt-[env(safe-area-inset-top)] lg:!hidden">
        <button type="button" class="flex size-11 items-center justify-center rounded-lg text-ink hover:bg-canvas" @click="menu = true" aria-label="Buka menu">
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
        <span class="min-w-0 flex-1 truncate px-2 text-center text-sm font-semibold">{{ $activeCompany->name }}</span>
        <x-bell />
    </header>

    <div x-show="menu" x-cloak class="fixed inset-0 z-40 bg-black/40 lg:hidden" @click="menu = false"></div>

    <aside
        class="fixed inset-y-0 left-0 z-50 flex w-[232px] -translate-x-full flex-col gap-4 overflow-y-auto bg-brand-900 px-4 py-5 text-brand-text transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
        :class="{ 'translate-x-0': menu }"
        aria-label="Navigasi utama">

        {{-- Logo hanya di drawer mobile; versi desktop ada di top bar. --}}
        <div class="flex items-center gap-2.5 px-2 lg:hidden">
            <img src="{{ asset('images/logos/bgt.png') }}" alt="Logo Bina Group" class="size-11 rounded-[10px] bg-white object-contain p-[3px]">
            <div class="flex flex-col leading-tight">
                <span class="text-[15px] font-bold tracking-wide text-white">BINAGROUP</span>
                <span class="text-[11px] text-brand-mute">Service is Our Priority</span>
            </div>
        </div>

        {{-- Pemilih perusahaan --}}
        <div x-data="{ open: false }" class="relative">
            <button type="button" @click="open = !open" :aria-expanded="open" aria-label="Ganti perusahaan"
                    class="flex min-h-[52px] w-full items-center gap-2.5 rounded-[10px] border border-brand-750 bg-brand-800 px-2.5 py-1.5 text-left text-white">
                <img src="{{ asset($activeCompany->logo_path) }}" alt="" class="size-8 shrink-0 rounded-md bg-white object-contain p-0.5">
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="text-[11px] text-brand-mute">Perusahaan</span>
                    <span class="text-[13px] font-semibold leading-tight">{{ $activeCompany->name }}</span>
                </span>
                @if ($userCompanies->count() > 1)
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 10l5 5 5-5"/></svg>
                @endif
            </button>

            @if ($userCompanies->count() > 1)
                <div x-show="open" x-cloak @click.outside="open = false" class="absolute inset-x-0 top-full z-10 mt-1 rounded-[10px] bg-white p-1 text-ink shadow-lg">
                    @foreach ($userCompanies as $company)
                        <form method="POST" action="{{ route('company.switch') }}" data-confirm-title="Ganti ke {{ $company->name }}?" data-confirm-message="Data yang tampil akan mengikuti perusahaan ini." data-confirm-ok="Ganti" data-loading-text="Mengganti perusahaan…">
                            @csrf
                            <input type="hidden" name="company_id" value="{{ $company->id }}">
                            <button type="submit" class="flex min-h-11 w-full items-center gap-2.5 rounded-lg px-2 text-left text-[13px] hover:bg-brand-50 {{ $company->is($activeCompany) ? 'bg-brand-50 font-semibold' : '' }}">
                                <img src="{{ asset($company->logo_path) }}" alt="" class="size-7 object-contain">
                                <span class="flex-1">{{ $company->name }}</span>
                                @if ($company->is($activeCompany))<svg class="size-4 text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>@endif
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>

        <nav class="flex flex-col gap-1" aria-label="Menu">
            @foreach ($menu as $item)
                @php($on = request()->routeIs($item['match']))
                <a href="{{ route($item['route']) }}"
                   @class(['flex min-h-11 items-center gap-2.5 rounded-lg px-2.5 text-[13px]', 'bg-brand-800 font-semibold text-white' => $on, 'font-medium text-brand-text hover:bg-white/10' => ! $on])
                   @if ($on) aria-current="page" @endif>
                    <svg class="size-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item['icon'] }}"/></svg>
                    <span class="flex-1 leading-tight">{{ $item['label'] }}</span>
                    @if ($item['badge'] > 0)<span class="min-w-5 rounded-full bg-accent px-1.5 text-center text-[11px] font-bold leading-5 text-brand-900" aria-label="{{ $item['badge'] }} menunggu">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>@endif
                </a>
            @endforeach
        </nav>

        <div class="mt-auto flex flex-col gap-0.5 border-t border-brand-750 px-2 pt-3 text-[11px] leading-snug text-brand-mute">
            <span class="tracking-wider">CABANG AKTIF</span>
            <span class="text-[13px] font-semibold text-white">{{ $branchName }}</span>
            <span>{{ $scopeText }}</span>
        </div>

        {{-- Akun, hanya di drawer layar kecil (di desktop ada di kartu pengguna) --}}
        <div class="flex flex-col gap-1 border-t border-brand-750 pt-3 lg:hidden">
            <div class="px-2.5 text-[12px] text-brand-mute">{{ auth()->user()->name }} · {{ auth()->user()->email }}</div>
            <div x-data="pwaInstall" x-show="canInstall || ios" x-cloak>
                <button type="button" x-show="canInstall" @click="install()" class="flex min-h-11 w-full items-center rounded-lg px-2.5 text-[13px] font-medium text-brand-text hover:bg-white/10">Pasang aplikasi</button>
                <p x-show="ios" class="px-2.5 py-2 text-xs text-brand-mute">iPhone: ketuk Bagikan, lalu “Tambah ke Layar Utama”.</p>
            </div>
            <a href="{{ route('account.password.edit') }}" class="flex min-h-11 items-center rounded-lg px-2.5 text-[13px] font-medium text-brand-text hover:bg-white/10">Ganti kata sandi</a>
            <form method="POST" action="{{ route('logout') }}" data-dialog="confirm" data-confirm-title="Keluar dari akun?" data-confirm-message="Anda perlu masuk lagi untuk memakai aplikasi." data-confirm-ok="Keluar" data-danger data-loading-text="Keluar…">@csrf<button type="submit" class="flex min-h-11 w-full items-center rounded-lg px-2.5 text-[13px] font-medium text-brand-text hover:bg-white/10">Keluar</button></form>
        </div>
    </aside>

    <main class="min-w-0 px-4 pb-32 pt-5 sm:px-8 lg:pb-10 lg:pt-5">
        {{-- Baris atas desktop: logo di kiri, lonceng dan kartu pengguna di kanan --}}
        <div class="mb-3 hidden items-center justify-between gap-2 lg:flex">
            <div class="flex items-center gap-2.5">
                <img src="{{ asset('images/logos/bgt.png') }}" alt="Logo Bina Group" class="size-9 rounded-lg border border-line bg-white object-contain p-1">
                <div class="flex flex-col leading-tight">
                    <span class="text-[15px] font-bold tracking-wide text-ink">BINAGROUP</span>
                    <span class="text-[11px] text-muted">Service is Our Priority</span>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <x-bell />
                <div x-data="{ open: false }" @keydown.escape.window="open = false" class="relative">
                    <button type="button" @click="open = !open" :aria-expanded="open" class="flex min-h-11 items-center gap-2.5 rounded-xl px-2 text-left hover:bg-white">
                        <span class="flex size-9 items-center justify-center rounded-full bg-brand-100 text-[13px] font-bold text-brand-700">{{ $initials }}</span>
                        <span class="flex flex-col leading-tight"><span class="text-[13px] font-semibold">{{ auth()->user()->name }}</span><span class="text-[11px] text-muted">{{ $roleName }} · {{ $branchName }}</span></span>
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
        </div>

        <x-flash />
        @yield('content')
    </main>

    {{-- Menu lengkap untuk layar kecil: akun --}}
    <div class="fixed inset-x-0 bottom-0 z-30 lg:hidden" style="padding-bottom: env(safe-area-inset-bottom)">
        <nav aria-label="Navigasi aplikasi" class="relative mx-auto h-24 max-w-md px-4 pb-4 pt-7">
            <div class="relative flex h-[52px] items-center rounded-[26px] bg-white px-1.5 shadow-[0_8px_24px_rgba(16,24,40,0.12)]">
                @foreach ([$leftTabs, $rightTabs] as $group)
                    @if ($loop->last && ! $recruiterOnly)<span aria-hidden="true" class="w-[72px] shrink-0"></span>@endif
                    @foreach ($group as [$label, $route, $match, $icon])
                        @php($on = request()->routeIs($match))
                        <a href="{{ route($route) }}" aria-label="{{ $label }}" @if ($on) aria-current="page" @endif class="flex min-h-11 flex-1 items-center justify-center {{ $on ? 'text-brand-600' : 'text-[#98A2B3]' }}">
                            <span class="flex size-10 items-center justify-center rounded-full {{ $on ? 'bg-brand-50' : '' }}"><svg class="size-[21px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg></span>
                        </a>
                    @endforeach
                @endforeach
            </div>
            @unless ($recruiterOnly)
            <a href="{{ $checkInUrl }}" aria-label="GPS Check-in" class="absolute left-1/2 top-0.5 flex size-[60px] -translate-x-1/2 items-center justify-center rounded-full border-[6px] border-canvas bg-brand-600 shadow-[0_6px_16px_rgba(8,122,48,0.35)]">
                <svg class="size-[26px]" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z"/></svg>
            </a>
            @endunless
        </nav>
    </div>
</div>
<x-action-dialog />
</body>
</html>
