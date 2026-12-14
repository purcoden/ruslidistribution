@extends('layouts.app')

@section('title', 'Rate Inquiry · '.$inquiry->routeLabel())

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('rate-inquiries.index') }}" class="text-sm text-muted underline">← Rate Inquiry</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $inquiry->routeLabel() }}</h1>
            <p class="text-muted"><a class="hover:underline" href="{{ route('customers.show', $inquiry->customer) }}">{{ $inquiry->customer->name }}</a> · {{ $inquiry->status->label() }}</p>
        </div>
        <div class="flex gap-2">
            @if ($canQuote)<a href="{{ route('quotations.create', ['rate_inquiry_id' => $inquiry->id]) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Buat quotation</a>@endif
            @if ($canClose)<form method="POST" action="{{ route('rate-inquiries.close', $inquiry) }}">@csrf @method('PATCH')<button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-medium">Tutup</button></form>@endif
        </div>
    </header>

    <section class="rounded-xl border border-line bg-white p-5">
        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
            <div><dt class="text-muted">Layanan</dt><dd>{{ $services[$inquiry->service_type] ?? $inquiry->service_type }}</dd></div>
            <div><dt class="text-muted">Volume</dt><dd>{{ $inquiry->volume ?? '—' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-muted">Barang</dt><dd>{{ $inquiry->cargo }}</dd></div>
            <div><dt class="text-muted">Barang siap</dt><dd>{{ $inquiry->ready_on?->translatedFormat('j F Y') ?? '—' }}</dd></div>
            <div><dt class="text-muted">Diminta oleh</dt><dd>{{ $inquiry->requester->name }}</dd></div>
            @if ($inquiry->notes)<div class="sm:col-span-2"><dt class="text-muted">Catatan</dt><dd class="whitespace-pre-line">{{ $inquiry->notes }}</dd></div>@endif
        </dl>
    </section>

    @if ($inquiry->answer_cost)
        <section class="rounded-xl border border-brand-100 bg-brand-50 p-5 text-sm">
            <h2 class="font-semibold text-brand-700">Harga dari pricing</h2>
            <p class="mt-1 font-mono text-xl font-bold">{{ $inquiry->currency->format($inquiry->answer_cost) }}</p>
            <p class="text-muted">{{ $inquiry->answerer?->name }} · {{ $inquiry->answered_at?->translatedFormat('j M H.i') }}@if ($inquiry->valid_until) · berlaku s.d. {{ $inquiry->valid_until->translatedFormat('j M Y') }}@endif</p>
            @if ($inquiry->answer_notes)<p class="mt-2 whitespace-pre-line">{{ $inquiry->answer_notes }}</p>@endif
        </section>
    @endif

    @if ($canAnswer)
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">{{ $inquiry->answer_cost ? 'Perbarui harga' : 'Jawab dengan harga' }}</h2>
            <form method="POST" action="{{ route('rate-inquiries.answer', $inquiry) }}" class="grid gap-3 sm:grid-cols-2">
                @csrf @method('PATCH')
                <x-select name="currency" label="Mata uang" required :options="collect($currencies)->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()" :value="$inquiry->currency->value" />
                <x-field name="answer_cost" label="Harga / biaya" required x-money.decimal inputmode="decimal" hint="Rupiah tanpa desimal; mata uang lain boleh pakai desimal." />
                <x-field name="valid_until" label="Berlaku sampai" type="date" :min="now()->format('Y-m-d')" />
                <x-textarea name="answer_notes" label="Catatan" rows="2" class="sm:col-span-2" />
                <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Kirim harga</button></div>
            </form>
        </section>
    @endif
</div>
@endsection
