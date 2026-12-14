@extends('layouts.app')

@section('title', 'Nomor WhatsApp')

@section('content')
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Nomor WhatsApp</h1>
        <p class="text-muted">Satu nomor WhatsApp Business (Cloud API) per sales. Mode kirim: <strong>{{ $driver === 'cloud' ? 'Cloud API (nyata)' : 'Log (uji, tidak mengirim)' }}</strong></p>
    </header>

    <x-section-tabs group="whatsapp" active="wa-numbers.index" />

    <section class="rounded-xl border border-line bg-white">
        <ul class="divide-y divide-line">
            @forelse ($numbers as $number)
                <li class="flex flex-wrap items-center gap-3 p-4 text-sm">
                    <div class="min-w-0 flex-1"><div class="font-semibold">{{ $number->label }}</div>
                        <div class="text-muted">+{{ $number->display_phone }} · {{ $number->user?->name ?? 'Tanpa pemilik' }} · <span class="font-mono text-xs">{{ $number->phone_number_id }}</span></div></div>
                    <div class="w-44 text-xs" aria-label="Kuota kirim hari ini">
                        <div class="flex justify-between"><span class="text-muted">Hari ini</span><span class="font-mono">{{ $sentToday[$number->id] ?? 0 }} / {{ $dailyCap }}</span></div>
                        <div class="mt-1 h-1.5 rounded-full bg-canvas" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $dailyCap }}" aria-valuenow="{{ $sentToday[$number->id] ?? 0 }}"><div class="h-1.5 rounded-full {{ ($sentToday[$number->id] ?? 0) >= $dailyCap ? 'bg-red-500' : 'bg-brand-500' }}" style="width: {{ $dailyCap > 0 ? min(100, round(($sentToday[$number->id] ?? 0) / $dailyCap * 100)) : 0 }}%"></div></div>
                        <div class="mt-1 text-muted">7 hari: {{ $sentWeek[$number->id] ?? 0 }} terkirim</div>
                    </div>
                    <span @class(['rounded px-2 py-0.5 text-xs font-semibold', 'bg-brand-50 text-brand-700' => $number->active, 'bg-canvas text-muted' => ! $number->active])>{{ $number->active ? 'Aktif' : 'Nonaktif' }}</span>
                    @can('update', $number)
                        <form method="POST" action="{{ route('wa-numbers.toggle', $number) }}">@csrf @method('PATCH')<button class="min-h-11 rounded-lg border border-line px-3 text-sm">{{ $number->active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
                    @endcan
                </li>
            @empty
                <li class="p-10 text-center text-sm text-muted">Belum ada nomor terdaftar.</li>
            @endforelse
        </ul>
    </section>

    @if ($canCreate)
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Tambah nomor</h2>
            <form method="POST" action="{{ route('wa-numbers.store') }}" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <x-field name="label" label="Label" required placeholder="Mis. Sari - Jakarta" />
                <x-field name="display_phone" label="Nomor WhatsApp" required placeholder="0812…" />
                <x-field name="phone_number_id" label="Phone Number ID (Meta)" required inputmode="numeric" hint="Ada di WhatsApp Manager → API setup." />
                <x-select name="user_id" label="Pemilik (sales)" placeholder="Tanpa pemilik" :options="$members->pluck('name', 'id')->all()" />
                <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Tambah</button></div>
            </form>
            <p class="mt-3 text-xs text-muted">Token akses dan app secret disimpan di .env server (WHATSAPP_TOKEN, WHATSAPP_APP_SECRET), bukan di sini. Webhook: <span class="font-mono">{{ url('/webhooks/whatsapp') }}</span></p>
        </section>
    @endif
</div>
@endsection
