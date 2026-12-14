@extends('layouts.app')

@php
    $editing = $quotation->exists;
    $incoterms = ['EXW', 'FCA', 'FAS', 'FOB', 'CFR', 'CIF', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP'];
    $currencyMap = collect($currencies)->mapWithKeys(fn ($c) => [$c->value => ['exp' => $c->exp, 'rate' => $c->rate]])->all();
    $grouped = collect($items)->groupBy(fn ($i) => (string) ($i['section'] ?? ''));
    $sectionData = $grouped->map(fn ($rows, $title) => ['title' => $title, 'items' => $rows->values()->all()])->values()->all();
    $opts = old('pdf_options', null);
    $opt = fn (string $key) => $opts !== null ? (bool) ($opts[$key] ?? false) : $quotation->pdfOption($key);
@endphp

@section('title', $editing ? 'Ubah quotation' : 'Quotation baru')

@section('content')
<div class="mx-auto max-w-6xl">
<form method="POST" action="{{ $editing ? route('quotations.update', $quotation) : route('quotations.store') }}"
      x-data="quotationForm({{ \Illuminate\Support\Js::from(['sections' => $sectionData, 'currency' => old('currency', $quotation->currency->value), 'currencies' => $currencyMap, 'units' => $units, 'discount' => (string) old('discount', $quotation->currency->plain($quotation->discount)), 'tax' => (string) old('tax_rate', $quotation->tax_rate), 'rate' => (string) old('exchange_rate', $quotation->exchange_rate > 1 ? rtrim(rtrim(number_format($quotation->exchange_rate, 4, '.', ''), '0'), '.') : ''), 'minMargin' => $minMargin]) }})"
      class="flex flex-col gap-5">
    @csrf
    @if ($editing) @method('PUT') @endif
    <input type="hidden" name="rate_inquiry_id" value="{{ old('rate_inquiry_id', $quotation->rate_inquiry_id) }}">
    <input type="hidden" name="pdf_options[_present]" value="1">

    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ $editing ? route('quotations.show', $quotation) : route('quotations.index') }}" class="text-sm text-muted underline">← Kembali</a>
            <h1 class="mt-1 font-mono text-xl font-bold tracking-tight">{{ $editing ? $quotation->number : 'Quotation baru' }} @if ($editing && $quotation->revision_no > 0)<span class="ml-1 rounded bg-canvas px-2 py-0.5 font-sans text-xs font-semibold">Revisi {{ $quotation->revision_no }}</span>@endif</h1>
            <p class="text-sm text-muted">Layanan dan baris bebas diatur. Currency dan satuan mengikuti Konfigurasi.</p>
        </div>
        <div class="flex gap-2"><button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700">Simpan draft</button></div>
    </header>

    @if (! $editing && $templates->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="text-muted">Mulai dari template:</span>
            @foreach ($templates as $template)<a href="{{ route('quotations.create', ['template' => $template->id]) }}" class="flex min-h-10 items-center rounded-full border border-line bg-white px-3 hover:bg-canvas">{{ $template->name }}</a>@endforeach
        </div>
    @endif

    <div class="grid gap-5 lg:grid-cols-[1fr_320px]">
        <div class="flex min-w-0 flex-col gap-5">
            <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-6">
                <x-select name="customer_id" label="Customer" required placeholder="Pilih customer" class="sm:col-span-3" :options="$customers->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->city ? ' · '.$c->city : '')])->all()" :value="$quotation->customer_id" />
                <x-select name="opportunity_id" label="Opportunity (opsional)" placeholder="Tanpa opportunity" class="sm:col-span-3" :options="$opportunities->mapWithKeys(fn ($o) => [$o->id => $o->title])->all()" :value="$quotation->opportunity_id" />
                <x-field name="title" label="Judul penawaran" required class="sm:col-span-6" :value="$quotation->title" />
                <x-field name="valid_until" label="Berlaku sampai" type="date" required class="sm:col-span-2" :min="now()->format('Y-m-d')" :value="$quotation->valid_until?->format('Y-m-d')" />
                <label class="flex flex-col gap-1.5 sm:col-span-2"><span class="text-sm font-medium">Incoterms (opsional)</span>
                    <select name="incoterm" class="h-11 rounded-lg border border-line bg-white px-3 text-base"><option value="">—</option>@foreach ($incoterms as $term)<option value="{{ $term }}" @selected(old('incoterm', $quotation->incoterm) === $term)>{{ $term }}</option>@endforeach</select></label>
                <x-field name="incoterm_place" label="Tempat Incoterms" class="sm:col-span-2" placeholder="Jakarta" :value="$quotation->incoterm_place" />
                <x-select name="currency" label="Currency" required class="sm:col-span-2" x-model="currency" :options="collect($currencies)->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()" :value="$quotation->currency->value" />
                <div class="sm:col-span-2" x-show="!isBase" x-cloak>
                    <x-field name="exchange_rate" label="Kurs (Rp per 1 unit)" x-money.decimal inputmode="decimal" x-model="rate" hint="Otomatis dari kurs terbaru, bisa diubah. Dikunci saat diajukan." />
                </div>
            </section>

            @error('items')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror

            <template x-for="(section, si) in sections" :key="section.key">
                <section class="rounded-xl border border-line bg-white p-5">
                    <div class="mb-3 flex flex-wrap items-center gap-3">
                        <input x-model="section.title" placeholder="Layanan, mis. Ocean Freight" maxlength="80" aria-label="Layanan" class="h-11 min-w-48 flex-1 rounded-lg border border-line px-3 font-semibold">
                        <span class="font-mono text-xs text-muted" x-text="'Subtotal ' + money(sectionSubtotal(section))"></span>
                        <button type="button" @click="removeSection(si)" x-show="sections.length > 1" class="min-h-10 rounded-lg border border-red-300 px-3 text-xs font-medium text-red-700">Hapus layanan</button>
                    </div>
                    <div class="flex flex-col gap-3">
                        <template x-for="(item, ii) in section.items" :key="item.key">
                            <div class="grid gap-2 rounded-lg border border-line p-3 sm:grid-cols-12">
                                <input type="hidden" :name="`items[${flatIndex(si, ii)}][section]`" :value="section.title">
                                <label class="flex flex-col gap-1 sm:col-span-5"><span class="text-xs font-medium">Deskripsi</span>
                                    <input :name="`items[${flatIndex(si, ii)}][description]`" x-model="item.description" required maxlength="255" class="h-11 rounded-lg border border-line px-3"></label>
                                <label class="flex flex-col gap-1 sm:col-span-2"><span class="text-xs font-medium">Satuan</span>
                                    <select :name="`items[${flatIndex(si, ii)}][unit]`" x-model="item.unit" class="h-11 rounded-lg border border-line bg-white px-2">
                                        <option value="">—</option>
                                        <template x-for="u in units" :key="u"><option :value="u" x-text="u"></option></template>
                                        <template x-if="legacyUnit(item)"><option :value="item.unit" x-text="item.unit"></option></template>
                                    </select></label>
                                <label class="flex flex-col gap-1 sm:col-span-1"><span class="text-xs font-medium">Qty</span>
                                    <input :name="`items[${flatIndex(si, ii)}][qty]`" x-model="item.qty" required inputmode="decimal" class="h-11 rounded-lg border border-line px-3"></label>
                                <label class="flex flex-col gap-1 sm:col-span-2"><span class="text-xs font-medium">Harga jual</span>
                                    <input :name="`items[${flatIndex(si, ii)}][unit_price]`" x-model="item.price" x-money.decimal required inputmode="decimal" class="h-11 rounded-lg border border-line px-3 font-mono"></label>
                                <label class="flex flex-col gap-1 sm:col-span-2"><span class="text-xs font-medium">Biaya (internal)</span>
                                    <input :name="`items[${flatIndex(si, ii)}][unit_cost]`" x-model="item.cost" x-money.decimal inputmode="decimal" class="h-11 rounded-lg border border-line bg-canvas px-3 font-mono"></label>
                                <div class="flex justify-end sm:col-span-12"><button type="button" @click="removeItem(si, ii)" x-show="section.items.length > 1" class="text-xs text-red-700 underline">Hapus baris</button></div>
                            </div>
                        </template>
                    </div>
                    <button type="button" @click="addItem(si)" class="mt-3 min-h-10 rounded-lg border border-line px-3 text-sm font-medium text-brand-700">+ Tambah baris</button>
                </section>
            </template>

            <button type="button" @click="addSection()" class="flex min-h-12 items-center justify-center rounded-xl border-2 border-dashed border-line bg-white text-sm font-semibold text-brand-700 hover:bg-canvas">+ Tambah layanan (Ocean, Air, Customs, Trucking, atau nama bebas)</button>

            <section class="grid gap-4 rounded-xl border border-line bg-white p-5">
                <x-textarea name="terms" label="Syarat dan ketentuan" rows="5" :value="$quotation->terms" />
                <x-textarea name="notes" label="Catatan internal (tidak dicetak)" rows="2" :value="$quotation->notes" />
            </section>
        </div>

        <aside class="flex flex-col gap-4">
            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Ringkasan</h2>
                <dl class="grid gap-1.5 text-sm">
                    <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd class="font-mono" x-text="money(subtotal)"></dd></div>
                    <div class="flex items-center justify-between gap-3"><dt class="text-muted">Diskon</dt><dd><input name="discount" x-model="discount" x-money inputmode="decimal" class="h-9 w-32 rounded-lg border border-line px-2 text-right font-mono text-sm"></dd></div>
                    <div class="flex items-center justify-between gap-3"><dt class="text-muted">PPN (%)</dt><dd><input name="tax_rate" x-model="tax" type="number" step="0.01" min="0" max="100" required class="h-9 w-20 rounded-lg border border-line px-2 text-right font-mono text-sm"></dd></div>
                    <div class="flex justify-between"><dt class="text-muted">Pajak</dt><dd class="font-mono" x-text="money(taxAmount)"></dd></div>
                    <div class="mt-1 flex items-baseline justify-between border-t border-line pt-2"><dt class="font-semibold">Total estimasi</dt><dd class="font-mono text-lg font-bold" x-text="money(total)"></dd></div>
                    <div class="flex justify-between text-xs" x-show="idrEquivalent !== null" x-cloak><dt class="text-muted">Setara Rupiah</dt><dd class="font-mono" x-text="'Rp ' + Math.round(idrEquivalent).toLocaleString('id-ID')"></dd></div>
                </dl>
                <p class="mt-2 text-xs text-muted">Harga sudah termasuk pajak sesuai pengaturan di atas. Kolom biaya dan margin tidak tampil di PDF customer.</p>
            </section>

            <section class="rounded-xl border p-5" :class="margin < minMargin ? 'border-amber-300 bg-amber-50' : 'border-line bg-white'">
                <div class="flex items-center justify-between"><h2 class="font-semibold">Margin (internal)</h2><span class="font-mono text-xl font-bold" :class="margin < minMargin ? 'text-amber-700' : 'text-brand-700'" x-text="margin.toFixed(1).replace('.', ',') + '%'"></span></div>
                <dl class="mt-2 grid gap-1 text-sm"><div class="flex justify-between"><dt class="text-muted">Total biaya</dt><dd class="font-mono" x-text="money(costTotal)"></dd></div><div class="flex justify-between"><dt class="text-muted">Laba kotor</dt><dd class="font-mono" x-text="money(grossProfit)"></dd></div></dl>
                <p x-show="margin < minMargin" x-cloak class="mt-2 text-xs font-medium text-amber-800">Di bawah batas minimum {{ rtrim(rtrim(number_format($minMargin, 2), '0'), '.') }}%. Quotation masuk antrean approval Manager.</p>
            </section>

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Alur persetujuan</h2>
                <ol class="flex flex-col gap-3 text-sm">
                    <li class="flex gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand-100 text-xs font-bold text-brand-700">1</span><span><strong>Sales menyusun quotation</strong><br><span class="text-xs text-muted">{{ auth()->user()->name }}@if ($editing && $quotation->revision_no > 0) · revisi {{ $quotation->revision_no }}@endif</span></span></li>
                    <li class="flex gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-amber-100 text-xs font-bold text-amber-800">2</span><span><strong>Approval Manager cabang</strong><br><span class="text-xs text-muted">Wajib bila margin di bawah batas</span></span></li>
                    <li class="flex gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-sky-100 text-xs font-bold text-sky-800">3</span><span><strong>Kirim PDF ke customer</strong><br><span class="text-xs text-muted">Email, tahap pipeline pindah otomatis</span></span></li>
                </ol>
            </section>

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Tampilan PDF</h2>
                <div class="flex flex-col gap-2 text-sm">
                    @foreach (['section_subtotals' => 'Tampilkan subtotal per layanan', 'combined_total' => 'Tampilkan total gabungan dalam IDR', 'hide_unit_prices' => 'Sembunyikan harga satuan', 'signature' => 'Tanda tangan digital sales'] as $key => $label)
                        <label class="flex min-h-10 items-center gap-3"><input type="checkbox" name="pdf_options[{{ $key }}]" value="1" @checked($opt($key)) class="size-5 rounded border-line text-brand-600"> {{ $label }}</label>
                    @endforeach
                </div>
            </section>
        </aside>
    </div>
</form>
</div>
@endsection
