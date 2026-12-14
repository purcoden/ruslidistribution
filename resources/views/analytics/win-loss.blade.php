@extends('layouts.app')

@section('title', 'Analisis Win/Loss')

@section('content')
@php($rp = fn ($v) => 'Rp '.number_format($v, 0, ',', '.'))
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="text-2xl font-bold tracking-tight">Analisis Win/Loss</h1><p class="text-muted">{{ $period->label() }}</p></div>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-field name="from" label="Dari" type="date" :value="$from" />
            <x-field name="to" label="Sampai" type="date" :value="$to" />
            <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-medium">Terapkan</button>
        </form>
    </header>

    <x-section-tabs group="analysis" active="analytics.win-loss" />

    <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-line bg-white p-5"><div class="text-sm text-muted">Win rate</div><div class="mt-1 text-2xl font-bold">{{ $winRate !== null ? $winRate.'%' : '—' }}</div><div class="mt-1 text-xs text-muted">{{ $won }} won · {{ $lost }} lost</div></div>
        <div class="rounded-xl border border-line bg-white p-5"><div class="text-sm text-muted">Rata-rata nilai deal</div><div class="mt-1 font-mono text-2xl font-bold">{{ $avgDeal !== null ? $rp($avgDeal) : '—' }}</div></div>
        <div class="rounded-xl border border-line bg-white p-5"><div class="text-sm text-muted">Lama siklus (won)</div><div class="mt-1 text-2xl font-bold">{{ $avgCycle !== null ? $avgCycle.' hari' : '—' }}</div><div class="mt-1 text-xs text-muted">Lead dibuat → ditutup</div></div>
        <div class="rounded-xl border border-line bg-white p-5"><div class="text-sm text-muted">Nilai yang hilang</div><div class="mt-1 font-mono text-2xl font-bold">{{ $rp($reasons->sum('value')) }}</div></div>
    </section>

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Alasan kalah</h2>
            @php($maxReason = max(1, $reasons->max('count')))
            <ul class="flex flex-col gap-3">
                @forelse ($reasons as $r)
                    <li><div class="flex justify-between text-sm"><span>{{ $r['name'] }}</span><span class="font-mono text-muted">{{ $r['count'] }} · {{ $rp($r['value']) }}</span></div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-canvas"><div class="h-full rounded-full bg-amber-500" style="width: {{ round($r['count'] / $maxReason * 100) }}%"></div></div></li>
                @empty<li class="text-sm text-muted">Tidak ada deal kalah pada periode ini.</li>@endforelse
            </ul>
        </section>

        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Per sumber lead</h2>
            <div class="overflow-x-auto"><table class="w-full text-left text-sm">
                <thead class="text-xs text-muted"><tr><th class="w-10 py-1 pr-3">No.</th><th class="py-1 pr-3">Sumber</th><th class="pr-3 text-right">Lead</th><th class="pr-3 text-right">Won</th><th class="pr-3 text-right">Win rate</th><th class="text-right">Omzet</th></tr></thead>
                <tbody>@forelse ($sources as $s)<tr class="border-t border-line"><td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-3">{{ $s['name'] }}</td><td class="pr-3 text-right font-mono">{{ $s['leads'] }}</td><td class="pr-3 text-right font-mono">{{ $s['won'] }}</td><td class="pr-3 text-right font-mono">{{ $s['win_rate'] !== null ? $s['win_rate'].'%' : '—' }}</td><td class="text-right font-mono">{{ $rp($s['revenue']) }}</td></tr>
                @empty<tr><td colspan="6" class="py-6 text-center text-muted">Tidak ada data.</td></tr>@endforelse</tbody>
            </table></div>
        </section>
    </div>

    <section class="rounded-xl border border-line bg-white p-5">
        <h2 class="mb-3 font-semibold">Per sales</h2>
        <div class="overflow-x-auto"><table class="w-full text-left text-sm">
            <thead class="text-xs text-muted"><tr><th class="w-10 py-1 pr-3">No.</th><th class="py-1 pr-3">Sales</th><th class="pr-3 text-right">Won</th><th class="pr-3 text-right">Lost</th><th class="pr-3 text-right">Win rate</th><th class="pr-3 text-right">Siklus</th><th class="text-right">Omzet</th></tr></thead>
            <tbody>@forelse ($bySales as $s)<tr class="border-t border-line"><td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-3 font-medium">{{ $s['name'] }}</td><td class="pr-3 text-right font-mono">{{ $s['won'] }}</td><td class="pr-3 text-right font-mono">{{ $s['lost'] }}</td><td class="pr-3 text-right font-mono">{{ $s['win_rate'] !== null ? $s['win_rate'].'%' : '—' }}</td><td class="pr-3 text-right font-mono">{{ $s['cycle_days'] !== null ? $s['cycle_days'].' hr' : '—' }}</td><td class="text-right font-mono">{{ $rp($s['revenue']) }}</td></tr>
            @empty<tr><td colspan="7" class="py-6 text-center text-muted">Tidak ada deal ditutup pada periode ini.</td></tr>@endforelse</tbody>
        </table></div>
    </section>
</div>
@endsection
