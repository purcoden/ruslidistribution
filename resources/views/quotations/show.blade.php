@extends('layouts.app')

@section('title', $quotation->number)

@section('content')
@php($rp = fn ($v) => $quotation->currency->format($v))
@php($status = $quotation->status->value)
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('quotations.index') }}" class="text-sm text-muted underline">← Quotation</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $quotation->title }}</h1>
            <p class="text-muted"><span class="font-mono">{{ $quotation->number }}</span> · <a class="hover:underline" href="{{ route('customers.show', $quotation->customer) }}">{{ $quotation->customer->name }}</a> · {{ $quotation->owner->name }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <x-quotation-badge :status="$quotation->status" />
                <span class="text-xs text-muted">Berlaku s.d. {{ $quotation->valid_until->translatedFormat('j F Y') }}</span>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($can['download'])
                <a href="{{ route('quotations.pdf', $quotation) }}" target="_blank" rel="noopener" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Unduh PDF</a>
            @endif
            @if ($can['update'] && $quotation->isEditable())
                <a href="{{ route('quotations.edit', $quotation) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Ubah</a>
                <form method="POST" action="{{ route('quotations.submit', $quotation) }}">@csrf
                    <button class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Ajukan</button></form>
            @endif
            @if ($can['update'] && $status === 'approved')
                <form method="POST" action="{{ route('quotations.send', $quotation) }}">@csrf
                    <button class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Tandai terkirim</button></form>
            @endif
            @if ($can['update'] && in_array($status, ['approved', 'sent', 'rejected', 'expired']))
                <form method="POST" action="{{ route('quotations.revise', $quotation) }}">@csrf
                    <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-medium">Buat revisi</button></form>
            @endif
            @if ($can['delete'])
                <form method="POST" action="{{ route('quotations.destroy', $quotation) }}" data-confirm-title="Hapus draft ini?" data-confirm-ok="Hapus" data-danger>@csrf @method('DELETE')
                    <button class="min-h-11 rounded-lg border border-red-300 bg-white px-4 text-sm font-medium text-red-700">Hapus</button></form>
            @endif
        </div>
    </header>

    @if ($quotation->approval_note && $status === 'draft')
        <p class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">Dikembalikan approver: {{ $quotation->approval_note }}</p>
    @endif

    @if ($status === 'pending_approval' && $can['approve'])
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-5">
            <h2 class="font-semibold text-amber-900">Margin {{ $quotation->margin_pct }}% di bawah batas {{ rtrim(rtrim(number_format($minMargin, 2), '0'), '.') }}%</h2>
            <form method="POST" action="{{ route('quotations.approval', $quotation) }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf @method('PATCH')
                <x-field name="note" label="Catatan (wajib bila menolak)" class="min-w-64 flex-1" />
                <button name="decision" value="reject" class="min-h-11 rounded-lg border border-line bg-white px-4 font-medium">Kembalikan</button>
                <button name="decision" value="approve" class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Setujui</button>
            </form>
        </section>
    @elseif ($status === 'pending_approval')
        <p class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">Menunggu approval Manager karena margin di bawah batas.</p>
    @endif

    @if ($status === 'sent' && $can['update'])
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Keputusan customer</h2>
            <form method="POST" action="{{ route('quotations.decision', $quotation) }}" class="flex flex-wrap items-end gap-3">
                @csrf @method('PATCH')
                <x-field name="note" label="Catatan (wajib bila ditolak)" class="min-w-64 flex-1" />
                <button name="decision" value="reject" class="min-h-11 rounded-lg border border-red-300 bg-white px-4 font-medium text-red-700">Ditolak</button>
                <button name="decision" value="accept" class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Diterima</button>
            </form>
            @if ($quotation->isExpired())<p class="mt-2 text-xs text-muted">Sudah lewat tanggal berlaku.</p>@endif
        </section>
    @endif

    @if ($quotation->decision_note)
        <p class="rounded-lg border border-line bg-white px-4 py-3 text-sm">Catatan keputusan: {{ $quotation->decision_note }}</p>
    @endif

    @if ($revisions->count() > 1 || ($revisions->count() === 1 && $revisions->first()->id !== $quotation->id))
        <section class="rounded-xl border border-line bg-white p-5 text-sm">
            <h2 class="mb-2 font-semibold">Versi</h2>
            <ul class="flex flex-wrap gap-2">
                @foreach ($revisions as $revision)
                    <li><a href="{{ route('quotations.show', $revision) }}" @class(['flex min-h-10 items-center gap-2 rounded-full border px-3 font-mono text-xs', 'border-brand-900 bg-brand-900 text-white' => $revision->id === $quotation->id, 'border-line bg-white' => $revision->id !== $quotation->id])>{{ $revision->number }} <span class="font-sans">· {{ $revision->status->label() }}</span></a></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($can['update'] && in_array($status, ['approved', 'sent']))
        <section class="rounded-xl border border-line bg-white p-5" x-data="{ open: {{ $errors->hasAny(['to', 'to.*', 'cc.*', 'subject', 'message']) ? 'true' : 'false' }} }">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">Kirim lewat email</h2>
                <button type="button" @click="open = !open" class="min-h-11 rounded-lg border border-line px-3 text-sm font-medium" x-text="open ? 'Tutup' : '{{ $status === 'sent' ? 'Kirim ulang' : 'Tulis email' }}'"></button>
            </div>
            <form x-show="open" x-cloak method="POST" action="{{ route('quotations.email', $quotation) }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                @csrf
                <x-field name="to" label="Kepada" required class="sm:col-span-2" :value="$emailSuggestions->first()" hint="Pisahkan beberapa alamat dengan koma (maks. 5)." />
                <x-field name="cc" label="CC (opsional)" class="sm:col-span-2" />
                <x-field name="subject" label="Subjek" required class="sm:col-span-2" :value="$defaultSubject" />
                <x-textarea name="message" label="Pesan" rows="6" required class="sm:col-span-2" :value="$defaultMessage" />
                <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Kirim email + PDF</button>
                    @if ($status === 'approved')<span class="ml-2 text-xs text-muted">Quotation otomatis ditandai terkirim.</span>@endif</div>
            </form>
        </section>
    @endif

    <section class="rounded-xl border border-line bg-white p-5">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2"><h2 class="font-semibold">Item</h2>
            @if ($quotation->incoterm)<span class="text-sm text-muted">Incoterms <strong class="text-ink">{{ $quotation->incoterm }}{{ $quotation->incoterm_place ? ' '.$quotation->incoterm_place : '' }}</strong></span>@endif</div>
        <div class="overflow-x-auto">
            @php($no = 0)
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-muted"><tr><th class="w-10 py-1 pr-3">No.</th><th class="py-1 pr-3">Deskripsi</th><th class="pr-3">Jumlah</th><th class="pr-3 text-right">Harga</th><th class="text-right">Total</th></tr></thead>
                @foreach ($quotation->items->groupBy(fn ($i) => $i->section?->title ?? '') as $title => $rows)
                    <tbody>
                        @if ($title !== '')
                            <tr class="bg-brand-50"><td colspan="4" class="px-2 py-1.5 text-xs font-semibold text-brand-700">{{ $title }}</td><td class="px-2 text-right font-mono text-xs text-brand-700">{{ $rp($rows->sum(fn ($i) => $i->lineTotalInDocument($quotation))) }}</td></tr>
                        @endif
                        @foreach ($rows as $item)
                            @php($lc = $item->lineCurrency($quotation))
                            <tr class="border-t border-line">
                                <td class="py-2 pr-3 tabular-nums text-muted">{{ ++$no }}</td>
                                <td class="py-2 pr-3">{{ $item->description }}</td>
                                <td class="pr-3 whitespace-nowrap">{{ rtrim(rtrim(number_format($item->qty, 2, ',', '.'), '0'), ',') }} {{ $item->unit }}</td>
                                <td class="pr-3 text-right font-mono">{{ $lc->format($item->unit_price) }}</td>
                                <td class="text-right font-mono">{{ $lc->format($item->lineTotal()) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
        <dl class="mt-4 ml-auto grid max-w-sm gap-1 text-sm">
            @if ($quotation->hasForeignLines())
                @php($foreign = $quotation->foreignTotals())
                <div class="flex justify-between"><dt class="text-muted">Subtotal {{ $quotation->currency->value }}</dt><dd class="font-mono">{{ $rp($quotation->subtotal - collect($foreign)->sum('base')) }}</dd></div>
                @foreach ($foreign as $f)
                    <div class="flex justify-between"><dt class="text-muted">Subtotal {{ $f['currency']->value }}</dt><dd class="font-mono">{{ $f['currency']->format($f['minor']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">{{ $f['currency']->value }} dalam IDR (kurs {{ number_format($f['rate'], 2, ',', '.') }})</dt><dd class="font-mono">{{ $rp($f['base']) }}</dd></div>
                @endforeach
            @endif
            <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd class="font-mono">{{ $rp($quotation->subtotal) }}</dd></div>
            @if ($quotation->discount > 0)<div class="flex justify-between"><dt class="text-muted">Diskon</dt><dd class="font-mono">−{{ $rp($quotation->discount) }}</dd></div>@endif
            <div class="flex justify-between"><dt class="text-muted">PPN {{ rtrim(rtrim(number_format($quotation->tax_rate, 2), '0'), '.') }}%</dt><dd class="font-mono">{{ $rp($quotation->tax) }}</dd></div>
            <div class="flex justify-between border-t border-line pt-1 text-base font-bold"><dt>Total</dt><dd class="font-mono">{{ $rp($quotation->total) }}</dd></div>
            @if (! $quotation->currency->isBase())<div class="flex justify-between text-xs"><dt class="text-muted">Kurs {{ number_format($quotation->exchange_rate, 2, ',', '.') }} · setara</dt><dd class="font-mono">Rp {{ number_format($quotation->totalInIdr(), 0, ',', '.') }}</dd></div>@endif
            <div class="mt-2 flex justify-between text-xs"><dt class="text-muted">Biaya internal · margin</dt><dd class="font-mono">{{ $rp($quotation->cost) }} · {{ $quotation->margin_pct }}%</dd></div>
        </dl>
    </section>

    @can('create', \App\Modules\Quotations\Models\Quotation::class)
        <form method="POST" action="{{ route('quotations.template.store', $quotation) }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-5">
            @csrf
            <x-field name="name" label="Simpan sebagai template" class="min-w-64 flex-1" hint="Biaya internal tidak ikut tersimpan." />
            <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-medium">Simpan template</button>
        </form>
    @endcan

    @if ($quotation->terms || $quotation->notes)
        <section class="grid gap-4 rounded-xl border border-line bg-white p-5 text-sm">
            @if ($quotation->terms)<div><h2 class="mb-1 font-semibold">Syarat & ketentuan</h2><p class="whitespace-pre-line">{{ $quotation->terms }}</p></div>@endif
            @if ($quotation->notes)<div><h2 class="mb-1 font-semibold">Catatan internal</h2><p class="whitespace-pre-line text-muted">{{ $quotation->notes }}</p></div>@endif
        </section>
    @endif
</div>
@endsection
