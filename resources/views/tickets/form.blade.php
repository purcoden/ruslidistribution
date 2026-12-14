@extends('layouts.app')

@section('title', 'Buat tiket IT')

@section('content')
<div class="mx-auto flex max-w-2xl flex-col gap-5">
    <header>
        <a href="{{ route('tickets.index') }}" class="text-sm text-muted underline">← Tiket IT</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $canDispatch ? 'Buat tiket / penugasan IT' : 'Buat tiket IT' }}</h1>
        <p class="text-muted">Laporkan kendala PC, jaringan, email, sistem, atau perangkat lain ke tim IT.</p>
    </header>

    <form method="POST" action="{{ route('tickets.store') }}" class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2" enctype="multipart/form-data" x-data="{ onsite: {{ old('onsite') ? 'true' : 'false' }} }" data-confirm-title="Kirim tiket ke tim IT?" data-confirm-message="Tim IT diberi tahu dan Anda bisa memantau progresnya di sini." data-confirm-ok="Kirim tiket">
        @csrf
        <x-select name="category" label="Jenis kendala" required :options="$categories" :value="old('category', 'pc')" />
        <x-select name="priority" label="Prioritas" required :options="$priorities" :value="old('priority', 'normal')" />
        <x-field name="title" label="Ringkasan kendala" required class="sm:col-span-2" placeholder="Mis. Laptop tidak bisa menyala" maxlength="150" />
        <x-textarea name="description" label="Penjelasan" required rows="5" class="sm:col-span-2" placeholder="Apa yang terjadi, sejak kapan, dan pesan error yang muncul (bila ada)." />
        <x-field name="location" label="Lokasi / perangkat" placeholder="Mis. Lantai 2, meja Finance, laptop LTP-017" maxlength="150" />
        <x-field name="contact_phone" label="Nomor yang bisa dihubungi" type="tel" :value="old('contact_phone', $phone)" maxlength="30" />
        <div class="flex flex-col gap-1.5 sm:col-span-2">
            <label for="attachments" class="text-sm font-medium">Foto / screenshot (opsional)</label>
            <input id="attachments" name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.pdf" class="text-sm file:mr-3 file:min-h-11 file:rounded-lg file:border file:border-line file:bg-white file:px-3">
            <p class="text-xs text-muted">Lampirkan foto layar, pesan error, atau perangkat yang bermasalah. Maksimal {{ config('tickets.attachments.max') }} berkas JPG, PNG, atau PDF, {{ (int) (config('tickets.attachments.max_kb') / 1024) }} MB per berkas.</p>
            @foreach (['attachments', 'attachments.0', 'attachments.1', 'attachments.2'] as $f)@error($f)<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror @endforeach
        </div>
        @if ($canDispatch)
            <div class="rounded-lg border border-blue-200 bg-blue-50 p-4 sm:col-span-2">
                <label class="flex min-h-11 items-center gap-3 text-sm font-medium"><input type="checkbox" name="onsite" value="1" x-model="onsite" @checked(old('onsite')) class="size-5 rounded border-line text-brand-600"> Penugasan kunjungan ke cabang (staf IT datang langsung)</label>
                <div x-show="onsite" x-cloak class="mt-3 grid gap-4 sm:grid-cols-3">
                    <x-select name="visit_branch_id" label="Cabang yang dikunjungi" placeholder="Pilih cabang" :options="$branches" :value="old('visit_branch_id')" />
                    <x-field name="visit_date" label="Tanggal kunjungan" type="date" :min="now()->format('Y-m-d')" :value="old('visit_date', now()->format('Y-m-d'))" />
                    <x-field name="visit_time" label="Jam" type="time" :value="old('visit_time', '09:00')" />
                </div>
            </div>
        @endif
        @if ($canAssign)
            <x-select name="assignee_id" label="Tugaskan ke staf IT" placeholder="Biar tim IT yang mengambil" :options="$staff->pluck('name', 'id')->all()" :value="old('assignee_id')" class="sm:col-span-2" />
        @endif
        <div class="flex justify-end gap-2 sm:col-span-2">
            <a href="{{ route('tickets.index') }}" class="flex min-h-11 items-center rounded-lg border border-line px-4 text-sm font-medium">Batal</a>
            <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Kirim tiket</button>
        </div>
    </form>
</div>
@endsection
