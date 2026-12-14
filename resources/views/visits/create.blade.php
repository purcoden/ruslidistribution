@extends('layouts.app')

@section('title', 'Jadwalkan kunjungan')

@section('content')
<div class="mx-auto flex max-w-2xl flex-col gap-5">
    <header>
        <a href="{{ route('visits.index') }}" class="text-sm text-muted underline">← Kunjungan</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Jadwalkan kunjungan</h1>
        @if ($needsApproval)
            <p class="text-muted">Jadwal akan diajukan ke supervisor. Check-in bisa dilakukan setelah disetujui.</p>
        @endif
    </header>

    <form method="POST" action="{{ route('visits.store') }}" class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
        @csrf
        <x-select name="customer_id" label="Customer" required placeholder="Pilih customer" class="sm:col-span-2"
                  :options="$customers->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->city ? ' · '.$c->city : '')])->all()" :value="$selected" />
        <x-select name="opportunity_id" label="Opportunity (opsional)" placeholder="Tanpa opportunity" class="sm:col-span-2"
                  hint="Bila dipilih, opportunity New/Contacted otomatis pindah ke Field Visit Scheduled."
                  :options="$opportunities->mapWithKeys(fn ($o) => [$o->id => $o->title])->all()" />
        <x-field name="date" label="Tanggal" type="date" required :min="now()->format('Y-m-d')" :value="now()->format('Y-m-d')" />
        <x-field name="time" label="Jam" type="time" required value="10:00" />
        @if ($assignees->isNotEmpty())
            <x-select name="user_id" label="Sales yang berkunjung" placeholder="Saya sendiri" class="sm:col-span-2" :options="$assignees->pluck('name', 'id')->all()" />
        @endif
        <x-field name="purpose" label="Tujuan kunjungan" required class="sm:col-span-2" placeholder="Mis. presentasi layanan, survei gudang" />
        <div class="sm:col-span-2"><button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $needsApproval ? 'Ajukan jadwal' : 'Simpan jadwal' }}</button></div>
    </form>
</div>
@endsection
