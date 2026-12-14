@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
@php($hour = now()->hour)
<div class="mx-auto flex max-w-6xl flex-col gap-6">
    <header>
        <p class="text-sm text-muted">{{ now()->translatedFormat('l, j F Y') }}</p>
        <h1 class="mt-0.5 text-2xl font-bold tracking-tight">Selamat {{ $hour < 11 ? 'pagi' : ($hour < 15 ? 'siang' : ($hour < 18 ? 'sore' : 'malam')) }}, {{ $firstName }}</h1>
    </header>

    <section class="relative overflow-hidden rounded-2xl bg-brand-900 p-6 text-white sm:p-8" aria-labelledby="group-title">
        <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-4">
                <img src="{{ asset(config('group.logo')) }}" alt="" class="size-16 shrink-0 rounded-2xl bg-white object-contain p-1.5">
                <div>
                    <h2 id="group-title" class="text-xl font-bold sm:text-2xl">{{ config('group.name') }}</h2>
                    <p class="mt-0.5 text-sm uppercase tracking-[0.2em] text-brand-mute">{{ config('group.tagline') }}</p>
                </div>
            </div>
            <div class="text-sm text-brand-text sm:text-right">
                <p>Anda sedang bekerja di</p>
                <p class="text-base font-semibold text-white">{{ $activeCompany->name }}</p>
                <p>sebagai {{ $roleName }}</p>
            </div>
        </div>
    </section>

    <section aria-labelledby="companies-title" class="flex flex-col gap-3">
        <div class="flex items-end justify-between gap-3">
            <div>
                <h2 id="companies-title" class="text-lg font-semibold">Unit usaha</h2>
                <p class="text-sm text-muted">Perusahaan di bawah {{ config('group.short_name') }} yang bisa Anda akses.</p>
            </div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($userCompanies as $company)
                @php($active = $company->is($activeCompany))
                <article @class(['flex items-center gap-4 rounded-xl border bg-white p-4', 'border-brand-600 ring-1 ring-brand-600' => $active, 'border-line' => ! $active])>
                    <img src="{{ asset($company->logo_path) }}" alt="" class="h-20 w-auto shrink-0 rounded-lg">
                    <div class="flex min-w-0 flex-1 flex-col gap-2">
                        <h3 class="font-semibold leading-tight">{{ $company->name }}</h3>
                        @if ($active)
                            <span class="self-start rounded-md bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">Sedang aktif</span>
                        @else
                            <form method="POST" action="{{ route('company.switch') }}" data-confirm-title="Ganti ke {{ $company->name }}?" data-confirm-message="Role dan izin akan mengikuti perusahaan ini." data-confirm-ok="Ganti" data-loading-text="Mengganti perusahaan…">
                                @csrf
                                <input type="hidden" name="company_id" value="{{ $company->id }}">
                                <button type="submit" class="min-h-9 rounded-lg border border-line px-3 text-xs font-medium hover:bg-canvas">Buka perusahaan ini</button>
                            </form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    @if ($canView && $stats !== [])
        <section aria-labelledby="stats-title" class="flex flex-col gap-3">
            <h2 id="stats-title" class="text-lg font-semibold">Ringkasan {{ $activeCompany->name }}</h2>
            <dl class="grid grid-cols-3 gap-3 sm:gap-4">
                @foreach ($stats as $label => $value)
                    <div class="rounded-xl border border-line bg-white p-3 sm:p-5">
                        <dt class="text-xs text-muted sm:text-sm">{{ $label }}</dt>
                        <dd class="mt-1 text-2xl font-bold tabular-nums sm:text-3xl">{{ number_format($value, 0, ',', '.') }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    @php($shortcuts = collect([
        ['Pengguna', 'Tambah pengguna, ubah role, dan reset kata sandi.', 'users.index', 'users.view'],
        ['Role & izin', 'Atur izin tiap role di perusahaan aktif.', 'roles.index', 'users.view'],
        ['Profil perusahaan', 'Nama dan badan hukum perusahaan aktif.', 'companies.index', 'companies.view'],
    ])->filter(fn ($s) => auth()->user()->can($s[3])))
    @if ($shortcuts->isNotEmpty())
        <section aria-labelledby="shortcut-title" class="flex flex-col gap-3">
            <h2 id="shortcut-title" class="text-lg font-semibold">Pengaturan</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach ($shortcuts as [$label, $hint, $route])
                    <a href="{{ route($route) }}" class="group flex flex-col gap-1 rounded-xl border border-line bg-white p-5 hover:border-brand-600">
                        <span class="flex items-center justify-between font-semibold">{{ $label }}<span class="text-brand-600 transition-transform group-hover:translate-x-0.5" aria-hidden="true">→</span></span>
                        <span class="text-sm text-muted">{{ $hint }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
