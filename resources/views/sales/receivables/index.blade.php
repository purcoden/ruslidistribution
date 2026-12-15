@extends('layouts.app')

@section('title', 'Receivables')

@section('content')
@php use App\Support\Money; @endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header><h1 class="text-2xl font-bold tracking-tight">Receivables</h1><p class="text-muted">What customers owe {{ $activeCompany->name }}, by how late it is.</p></header>

    <x-section-tabs group="sales" active="sales.receivables.index" />

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6" aria-label="Totals">
        <div class="rounded-xl border border-line bg-white p-4 lg:col-span-1"><p class="text-xs text-muted">Total owing</p><p class="text-lg font-bold tabular-nums">{{ Money::format($totals['total']) }}</p></div>
        @foreach ($buckets as $key => $label)
            <div class="rounded-xl border border-line bg-white p-4"><p class="text-xs text-muted">{{ $label }}</p><p @class(['text-lg font-bold tabular-nums', 'text-red-700' => $key !== 'current' && $totals[$key] > 0])>{{ Money::format($totals[$key]) }}</p></div>
        @endforeach
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="By customer">
        @if ($rows->isEmpty())
            <p class="px-6 py-12 text-center text-sm text-muted">Nobody owes anything right now.</p>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted"><tr>
                        <th class="px-4 py-2.5 font-semibold">Customer</th>@foreach ($buckets as $label)<th class="px-4 py-2.5 text-right font-semibold">{{ $label }}</th>@endforeach<th class="px-4 py-2.5 text-right font-semibold">Total</th><th class="px-4 py-2.5"><span class="sr-only">Statement</span></th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($rows as $r)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5 font-medium">{{ $r['name'] }}</td>
                                @foreach ($buckets as $key => $label)<td @class(['whitespace-nowrap px-4 py-2.5 text-right tabular-nums', 'text-muted' => $r[$key] == 0, 'font-semibold text-red-700' => $key !== 'current' && $r[$key] > 0])>{{ $r[$key] == 0 ? '—' : Money::format($r[$key]) }}</td>@endforeach
                                <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums">{{ Money::format($r['total']) }}</td>
                                <td class="px-4 py-2.5 text-right">@if ($r['customer_id'])<a href="{{ route('sales.receivables.statement', $r['customer_id']) }}" target="_blank" rel="noopener" class="text-sm font-semibold text-brand-700 hover:underline">Statement</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <ul class="divide-y divide-line lg:hidden">
                @foreach ($rows as $r)
                    @php($meta = collect($buckets)->filter(fn ($l, $k) => $k !== 'current' && $r[$k] > 0)->map(fn ($l, $k) => $l.': '.Money::format($r[$k]))->values()->all())
                    @if ($r['customer_id'])
                        <x-mobile-card :title="$r['name']" :figure="Money::format($r['total'])" figure-label="owing" :meta="$meta">
                            <x-slot:actions><a href="{{ route('sales.receivables.statement', $r['customer_id']) }}" target="_blank" rel="noopener" class="flex min-h-10 items-center rounded-lg border border-line px-3 text-sm font-semibold">Statement</a></x-slot:actions>
                        </x-mobile-card>
                    @else
                        <x-mobile-card :title="$r['name']" :figure="Money::format($r['total'])" figure-label="owing" :meta="$meta" />
                    @endif
                @endforeach
            </ul>
        @endif
    </section>
</div>
@endsection
