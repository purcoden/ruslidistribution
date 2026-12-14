@extends('layouts.app')

@section('title', 'Rate Inquiry')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Rate Inquiry</h1>
            <p class="text-muted">Permintaan harga dari sales ke tim pricing</p>
        </div>
        @if ($canCreate)
            <a href="{{ route('rate-inquiries.create') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Minta harga</a>
        @endif
    </header>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Waktu respons pricing">
        @php
            $fmt = fn (?int $m) => $m === null ? '—' : ($m >= 120 ? round($m / 60, 1).' jam' : $m.' mnt');
        @endphp
        @foreach ([['Menunggu harga', $counts['open'], ''], ['Lewat SLA ('.$slaHours.' jam)', $overdue, $overdue > 0 ? 'text-red-700' : ''], ['Rata-rata respons, 30 hari', $fmt($avgMinutes), ''], ['Dijawab dalam SLA', $withinSlaPct === null ? '—' : $withinSlaPct.'%', '']] as [$label, $value, $tone])
            <div class="rounded-xl border border-line bg-white p-4"><div class="text-xs text-muted">{{ $label }}</div><div class="mt-1 text-2xl font-bold tabular-nums {{ $tone }}">{{ $value }}</div></div>
        @endforeach
    </section>

    <nav class="flex flex-wrap gap-2" aria-label="Status permintaan">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('rate-inquiries.index', ['tab' => $key]) }}"
               @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $tab === $key, 'border-line bg-white' => $tab !== $key])
               @if ($tab === $key) aria-current="page" @endif>{{ $label }} · {{ $counts[$key] }}</a>
        @endforeach
    </nav>

    <div class="grid gap-5 lg:grid-cols-5">
    <section class="rounded-xl border border-line bg-white lg:col-span-3">
        <ul class="divide-y divide-line">
            @forelse ($inquiries as $inquiry)
                <li>
                    <a href="{{ route('rate-inquiries.show', $inquiry) }}" class="flex items-start gap-3 p-4 hover:bg-canvas">
                        <div class="min-w-0 flex-1 text-sm">
                            <div class="font-semibold">{{ $inquiry->routeLabel() }}</div>
                            <div class="text-muted">{{ $inquiry->customer->name }} · {{ $inquiry->cargo }}</div>
                            <div class="text-xs text-muted">{{ $inquiry->requester->name }} · {{ $inquiry->created_at->diffForHumans() }}@if ($inquiry->status->value === 'open' && $inquiry->created_at->lt(now()->subHours($slaHours))) <span class="ml-1 rounded bg-red-100 px-1.5 py-0.5 font-semibold text-red-800">Lewat SLA</span>@endif</div>
                        </div>
                        @if ($inquiry->answer_cost)<div class="shrink-0 font-mono text-sm font-semibold">{{ $inquiry->currency->format($inquiry->answer_cost) }}</div>@endif
                    </a>
                </li>
            @empty
                <li class="p-10 text-center text-sm text-muted">Tidak ada permintaan di kelompok ini.</li>
            @endforelse
        </ul>
    </section>

    @if ($canCreate)
        <aside class="hidden lg:col-span-2 lg:block" aria-label="Catat permintaan harga">
            <h2 class="mb-2 font-semibold">Catat permintaan baru</h2>
            @include('rate-inquiries._form')
        </aside>
    @endif
    </div>
</div>
@endsection
