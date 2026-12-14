@extends('layouts.app')

@section('title', 'Konfigurasi · Currency')

@section('content')
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Konfigurasi</h1>
        <p class="text-muted">Daftar currency dan kurs ke Rupiah. Dipakai semua modul yang menampilkan currency.</p>
    </header>
    <x-section-tabs group="settings" active="settings.currencies" />
    @error('currency')<p class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror

    <section class="rounded-xl border border-line bg-white p-5">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">Currency &amp; kurs</h2>
                <p class="text-xs text-muted">Kurs otomatis diperbarui setiap hari pukul 07:05. Kurs manual tidak pernah ditimpa. Kurs yang sudah dipakai quotation terkunci di quotation itu.</p>
            </div>
            @if ($canUpdate)
                <form method="POST" action="{{ route('settings.currencies.sync') }}">@csrf
                    <button class="min-h-10 rounded-lg border border-line px-4 text-sm font-medium hover:bg-canvas">Perbarui kurs sekarang</button>
                </form>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-sm">
                <thead><tr class="border-b border-line text-left text-xs text-muted"><th class="py-2 pr-3">No.</th><th class="pr-3">Kode</th><th class="pr-3">Nama</th><th class="pr-3">Kurs (Rp per 1 unit)</th><th class="pr-3">Mode kurs</th><th class="pr-3">Pembaruan</th><th class="pr-3">Aktif</th><th></th></tr></thead>
                <tbody>
                @foreach ($currencies as $c)
                    <tr class="border-b border-line align-top">
                        <td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td>
                        <td class="pr-3 py-2 font-mono font-semibold">{{ $c->code }}@if ($c->isBase())<span class="ml-1 rounded bg-canvas px-1.5 py-0.5 font-sans text-[10px] font-semibold text-muted">DASAR</span>@endif</td>
                        <td class="pr-3"><input form="cur-{{ $c->id }}" name="name" value="{{ $c->name }}" maxlength="60" @disabled(! $canUpdate) class="h-10 w-full rounded-lg border border-line px-2"></td>
                        <td class="pr-3">
                            @if ($c->isBase())
                                <span class="font-mono text-muted">1</span>
                            @else
                                <input form="cur-{{ $c->id }}" name="rate_idr" value="{{ $c->rate_idr !== null ? rtrim(rtrim(number_format($c->rate_idr, 4, '.', ''), '0'), '.') : '' }}" x-money.decimal inputmode="decimal" placeholder="belum ada" @disabled(! $canUpdate) class="h-10 w-36 rounded-lg border border-line px-2 text-right font-mono">
                            @endif
                        </td>
                        <td class="pr-3">
                            @unless ($c->isBase())
                                <select form="cur-{{ $c->id }}" name="auto_rate" @disabled(! $canUpdate) class="h-10 rounded-lg border border-line bg-white px-2">
                                    <option value="1" @selected($c->auto_rate)>Otomatis</option>
                                    <option value="0" @selected(! $c->auto_rate)>Manual</option>
                                </select>
                            @endunless
                        </td>
                        <td class="pr-3 text-xs text-muted">{{ $c->rate_updated_at?->timezone(config('app.timezone'))->translatedFormat('j M Y H:i') ?? '—' }}</td>
                        <td class="pr-3"><input type="hidden" form="cur-{{ $c->id }}" name="active" value="0"><input type="checkbox" form="cur-{{ $c->id }}" name="active" value="1" @checked($c->active) @disabled(! $canUpdate || $c->isBase()) class="size-5 rounded border-line text-brand-600" aria-label="Aktif"></td>
                        <td class="whitespace-nowrap py-2 text-right">
                            @if ($canUpdate)
                                <button form="cur-{{ $c->id }}" class="min-h-10 rounded-lg bg-brand-600 px-3 text-xs font-semibold text-white hover:bg-brand-700">Simpan</button>
                                @unless ($c->isBase())
                                    <button form="del-cur-{{ $c->id }}" class="min-h-10 rounded-lg border border-red-300 px-3 text-xs font-medium text-red-700">Hapus</button>
                                @endunless
                            @endif
                        </td>
                    </tr>
                    @error('rate_idr')@if (old('name') === $c->name)<tr><td colspan="8" class="pb-2 text-sm text-red-600">{{ $message }}</td></tr>@endif @enderror
                @endforeach
                </tbody>
            </table>
        </div>
        @foreach ($currencies as $c)
            <form id="cur-{{ $c->id }}" method="POST" action="{{ route('settings.currencies.update', $c) }}">@csrf @method('PUT')</form>
            @if ($canUpdate && ! $c->isBase())<form id="del-cur-{{ $c->id }}" method="POST" action="{{ route('settings.currencies.destroy', $c) }}" data-dialog="confirm" data-danger data-confirm-title="Hapus {{ $c->code }}?" data-confirm-message="Currency yang sudah dipakai quotation tidak bisa dihapus.">@csrf @method('DELETE')</form>@endif
        @endforeach
    </section>

    @if ($canUpdate)
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Tambah currency</h2>
            <form method="POST" action="{{ route('settings.currencies.store') }}" class="grid gap-3 sm:grid-cols-5">
                @csrf
                <x-field name="code" label="Kode (3 huruf)" required maxlength="3" placeholder="JPY" />
                <x-field name="name" label="Nama" required maxlength="60" placeholder="Yen Jepang" class="sm:col-span-2" />
                <x-select name="exponent" label="Desimal" required :options="['2' => '2 digit (sen)', '0' => 'Tanpa desimal']" value="2" />
                <x-field name="rate_idr" label="Kurs (opsional)" x-money.decimal inputmode="decimal" hint="Kosong = diambil otomatis." />
                <div class="sm:col-span-5"><button class="min-h-10 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700">Tambah</button></div>
            </form>
        </section>
    @endif
</div>
@endsection
