@extends('layouts.app')

@section('title', 'Aturan notifikasi')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <a href="{{ route('notifications.index') }}" class="text-sm text-muted underline">← Notifikasi</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Aturan notifikasi</h1>
        <p class="text-muted">Pilih notifikasi yang ingin Anda terima. Berlaku untuk semua perusahaan Anda.</p>
    </header>

    <form method="POST" action="{{ route('notifications.settings.update') }}" class="flex flex-col gap-5" data-confirm-title="Simpan aturan notifikasi?" data-confirm-message="Notifikasi yang dimatikan tidak akan muncul lagi." data-confirm-ok="Simpan">
        @csrf @method('PUT')
        @foreach ($groups as $group => $types)
            <section class="rounded-xl border border-line bg-white">
                <h2 class="border-b border-line px-5 py-3 text-sm font-semibold">{{ $group }}</h2>
                <ul class="divide-y divide-line">
                    @foreach ($types as $t)
                        <li>
                            <label class="flex min-h-14 items-start gap-3 px-5 py-3 text-sm">
                                <input type="checkbox" name="enabled[]" value="{{ $t['key'] }}" @checked($t['enabled']) @disabled($t['required'] ?? false)
                                       class="mt-0.5 size-5 rounded border-line text-brand-600">
                                <span class="min-w-0 flex-1"><span class="block font-medium">{{ $t['label'] }}</span><span class="block text-muted">{{ $t['hint'] }}@if ($t['required'] ?? false) Wajib aktif agar antrean persetujuan tidak terlewat.@endif</span></span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Simpan aturan</button></div>
    </form>
</div>
@endsection
