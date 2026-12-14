@extends('layouts.app')

@section('title', 'Konfigurasi · Satuan')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Konfigurasi</h1>
        <p class="text-muted">Daftar satuan harga. Dipakai semua form yang menampilkan satuan, mis. baris quotation.</p>
    </header>
    <x-section-tabs group="settings" active="settings.units" />

    <section class="rounded-xl border border-line bg-white p-5">
        <h2 class="mb-3 font-semibold">Satuan</h2>
        <ul class="flex flex-col divide-y divide-line">
            @forelse ($units as $u)
                <li class="py-2">
                    <form method="POST" action="{{ route('settings.units.update', $u) }}" class="flex flex-wrap items-center gap-2">
                        @csrf @method('PUT')
                        <input name="name" value="{{ $u->name }}" maxlength="30" required @disabled(! $canUpdate) aria-label="Nama satuan" class="h-10 min-w-48 flex-1 rounded-lg border border-line px-3">
                        <label class="flex min-h-10 items-center gap-2 text-sm"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked($u->active) @disabled(! $canUpdate) class="size-5 rounded border-line text-brand-600"> Aktif</label>
                        @if ($canUpdate)
                            <button class="min-h-10 rounded-lg bg-brand-600 px-3 text-xs font-semibold text-white hover:bg-brand-700">Simpan</button>
                            <button type="submit" form="del-unit-{{ $u->id }}" class="min-h-10 rounded-lg border border-red-300 px-3 text-xs font-medium text-red-700">Hapus</button>
                        @endif
                    </form>
                    @if ($canUpdate)<form id="del-unit-{{ $u->id }}" method="POST" action="{{ route('settings.units.destroy', $u) }}" data-dialog="confirm" data-danger data-confirm-title="Hapus satuan {{ $u->name }}?" data-confirm-message="Quotation lama tetap menampilkan satuannya.">@csrf @method('DELETE')</form>@endif
                    @error('name')@if (old('name') === $u->name)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@endif @enderror
                </li>
            @empty
                <li class="py-3 text-sm text-muted">Belum ada satuan.</li>
            @endforelse
        </ul>
    </section>

    @if ($canUpdate)
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Tambah satuan</h2>
            <form method="POST" action="{{ route('settings.units.store') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <x-field name="name" label="Nama satuan" required maxlength="30" placeholder="per kontainer" class="min-w-56 flex-1" />
                <button class="min-h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700">Tambah</button>
            </form>
        </section>
    @endif
</div>
@endsection
