@extends('layouts.app')

@section('title', 'Permintaan pengantaran')

@section('content')
@php($cfg = ['customers' => $customers->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'address' => $c->address])->all(), 'stops' => old('stops', $copy ? $copy->stops->map(fn ($s) => $s->only(['name', 'customer_id', 'address', 'pic_name', 'pic_phone', 'items']))->all() : [])])
@php($proof = old('proof', $copy?->proofRules() ?? ['photo' => true, 'receiver' => true, 'signature' => false]))
<div class="mx-auto flex max-w-3xl flex-col gap-5" x-data="messengerForm(@js($cfg))">
    <header>
        <a href="{{ route('messenger.index') }}" class="text-sm text-muted underline">← Messenger</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Permintaan pengantaran</h1>
        @if ($copy)<p class="text-muted">Disalin dari {{ $copy->number }}. Periksa lalu kirim.</p>@endif
    </header>

    <form method="POST" action="{{ route('messenger.store') }}" class="flex flex-col gap-5" data-confirm-title="Kirim permintaan?" data-confirm-message="Tugas dikirim ke koordinator atau langsung ke messenger yang dipilih." data-confirm-ok="Kirim">
        @csrf
        <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
            <x-field name="title" label="Judul tugas" required class="sm:col-span-2" placeholder="Mis. Antar DO PT Samudra Niaga" :value="$copy?->title" />
            <x-select name="kind" label="Jenis" required :options="$kinds" :value="$copy?->kind ?? 'document'" />
            <x-select name="priority" label="Prioritas" required :options="['normal' => 'Normal', 'urgent' => 'Mendesak']" :value="$copy?->priority ?? 'normal'" />
            <x-field name="due_date" label="Tenggat (tanggal)" type="date" :min="now()->format('Y-m-d')" :value="now()->format('Y-m-d')" />
            <x-field name="due_time" label="Jam" type="time" value="15:00" />
            <x-select name="branch_id" label="Cabang" placeholder="Cabang saya" :options="$branches->pluck('name', 'id')->all()" :value="$copy?->branch_id ?? $userBranch" />
            @if ($canAssign)
                <x-select name="assignee_id" label="Messenger" placeholder="Biar koordinator yang menugaskan" :options="$messengers->pluck('name', 'id')->all()" />
            @else
                <p class="self-end text-sm text-muted">Koordinator akan memilih messenger.</p>
            @endif
            <x-textarea name="notes" label="Catatan untuk messenger" rows="2" class="sm:col-span-2" :value="$copy?->notes" />
        </section>

        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="font-semibold">Tujuan</h2>
            <p class="mb-3 text-sm text-muted">Satu tugas bisa beberapa tujuan berurutan (antar customer, bank, instansi). Tiap tujuan punya bukti serah terima sendiri.</p>
            @error('stops')<p class="mb-3 text-sm text-red-700">{{ $message }}</p>@enderror
            <ol class="flex flex-col gap-3">
                <template x-for="(stop, i) in stops" :key="i">
                    <li class="rounded-lg border border-line p-3">
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <span class="text-sm font-semibold" x-text="'Tujuan ' + (i + 1)"></span>
                            <span class="flex gap-1">
                                <button type="button" @click="move(i, -1)" :disabled="i === 0" class="flex size-9 items-center justify-center rounded border border-line disabled:opacity-40" aria-label="Geser ke atas">↑</button>
                                <button type="button" @click="move(i, 1)" :disabled="i === stops.length - 1" class="flex size-9 items-center justify-center rounded border border-line disabled:opacity-40" aria-label="Geser ke bawah">↓</button>
                                <button type="button" @click="remove(i)" :disabled="stops.length === 1" class="flex size-9 items-center justify-center rounded border border-red-300 text-red-700 disabled:opacity-40" aria-label="Hapus tujuan">✕</button>
                            </span>
                        </div>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <select x-model="stop.customer_id" @change="pick(stop)" :name="`stops[${i}][customer_id]`" class="h-11 rounded-lg border border-line px-3 text-sm sm:col-span-2" aria-label="Customer (opsional)">
                                <option value="">Bukan customer / ketik manual</option>
                                <template x-for="c in customers" :key="c.id"><option :value="c.id" x-text="c.name"></option></template>
                            </select>
                            <input x-model="stop.name" :name="`stops[${i}][name]`" required maxlength="200" placeholder="Nama tujuan (perusahaan, bank, instansi)" class="h-11 rounded-lg border border-line px-3 text-sm sm:col-span-2">
                            <input x-model="stop.address" :name="`stops[${i}][address]`" maxlength="500" placeholder="Alamat" class="h-11 rounded-lg border border-line px-3 text-sm sm:col-span-2">
                            <input x-model="stop.pic_name" :name="`stops[${i}][pic_name]`" maxlength="120" placeholder="Nama PIC (opsional)" class="h-11 rounded-lg border border-line px-3 text-sm">
                            <input x-model="stop.pic_phone" :name="`stops[${i}][pic_phone]`" maxlength="30" placeholder="Telepon PIC" class="h-11 rounded-lg border border-line px-3 text-sm">
                            <textarea x-model="stop.items" :name="`stops[${i}][items]`" rows="2" maxlength="1000" placeholder="Dokumen yang dibawa (mis. DO No. 123, BL, packing list)" class="rounded-lg border border-line px-3 py-2 text-sm sm:col-span-2"></textarea>
                        </div>
                    </li>
                </template>
            </ol>
            <button type="button" @click="add()" x-show="stops.length < max" class="mt-3 min-h-11 rounded-lg border border-line px-4 text-sm font-medium">+ Tambah tujuan</button>
        </section>

        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="font-semibold">Bukti serah terima</h2>
            <p class="mb-3 text-sm text-muted">Pilih bukti yang diminta dari messenger. Lokasi selalu dicatat. Foto hanya dari kamera dan tidak menghalangi bila kamera bermasalah (ditandai "bukti belum lengkap").</p>
            <div class="flex flex-wrap gap-3 text-sm">
                @foreach (['photo' => 'Foto dokumen/tanda terima', 'receiver' => 'Nama penerima (wajib)', 'signature' => 'Tanda tangan penerima (wajib)'] as $key => $label)
                    <label class="flex min-h-11 items-center gap-2 rounded-lg border border-line px-3"><input type="checkbox" name="proof[{{ $key }}]" value="1" @checked($proof[$key] ?? false) class="size-5 rounded border-line text-brand-600"> {{ $label }}</label>
                @endforeach
            </div>
        </section>

        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Kirim permintaan</button></div>
    </form>
</div>
@endsection
