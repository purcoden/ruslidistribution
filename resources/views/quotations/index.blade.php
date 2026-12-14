@extends('layouts.app')

@section('title', 'Quotation')

@section('content')
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Quotation</h1>
            <p class="text-muted">{{ $activeCompany->name }}</p>
        </div>
        @if ($canCreate)
            <a href="{{ route('quotations.create') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Buat quotation</a>
        @endif
    </header>

    <nav class="flex flex-wrap gap-2" aria-label="Kelompok quotation">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('quotations.index', ['tab' => $key]) }}"
               @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $tab === $key, 'border-line bg-white' => $tab !== $key])
               @if ($tab === $key) aria-current="page" @endif>{{ $label }} · {{ $counts[$key] }}</a>
        @endforeach
    </nav>

    <section class="rounded-xl border border-line bg-white">
        <ul class="divide-y divide-line">
            @forelse ($quotations as $quotation)
                <li>
                    <a href="{{ route('quotations.show', $quotation) }}" class="flex items-start gap-3 p-4 hover:bg-canvas">
                        <div class="min-w-0 flex-1 text-sm">
                            <div class="font-semibold">{{ $quotation->customer->name }}</div>
                            <div class="text-muted">{{ $quotation->title }} · {{ $quotation->owner->name }}</div>
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs text-muted">{{ $quotation->number }}</span>
                                <x-quotation-badge :status="$quotation->status" />
                            </div>
                        </div>
                        <div class="shrink-0 text-right">
                            <div class="font-mono text-sm font-semibold">{{ $quotation->currency->format($quotation->total) }}</div>
                            <div class="text-xs text-muted">s.d. {{ $quotation->valid_until->translatedFormat('j M Y') }}</div>
                        </div>
                    </a>
                </li>
            @empty
                <li class="p-10 text-center text-sm text-muted">Tidak ada quotation di kelompok ini.</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
