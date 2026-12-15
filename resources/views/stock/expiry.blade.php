@extends('layouts.app')

@section('title', 'Expiry')

@section('content')
@php use App\Modules\Inventory\Support\StockLedger; @endphp
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Stock</h1>
        <p class="text-muted">Batches that have expired or expire within {{ $days }} days. Use them first, or adjust them out as expired.</p>
    </header>

    <x-section-tabs group="stock" active="stock.expiry" />

    <nav class="flex gap-2" aria-label="Period">
        @foreach ([30, 60, 90] as $d)
            <a href="{{ route('stock.expiry', ['days' => $d]) }}" @class(['flex min-h-10 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-600 bg-brand-50 text-brand-800' => $d === $days, 'border-line bg-white' => $d !== $days]) @if ($d === $days) aria-current="page" @endif>{{ $d }} days</a>
        @endforeach
    </nav>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Expiring batches">
        @if ($rows->isEmpty())
            <p class="px-5 py-14 text-center text-sm text-muted">Nothing expires within {{ $days }} days.</p>
        @else
            <x-card-list id="expiry-cards" label="Expiring batches" :paginator="$rows" everywhere>
                @foreach ($rows as $row)
                    @php($v = $row->batch->variant)
                    @php($expired = $row->batch->expiry_date->isPast())
                    <x-mobile-card :href="route('stock.card', $v)" :title="$v->product->name.($v->options ? ' · '.implode(' / ', $v->options) : '')"
                                   :subtitle="$v->sku.' · '.$row->location->name" :status="$expired ? 'Expired' : $row->batch->expiry_date->diffForHumans(['parts' => 1])" :tone="$expired ? 'danger' : 'warning'"
                                   :meta="[$multiCompany ? $v->company->name : null, 'Batch '.$row->batch->batch_number, 'Expires '.$row->batch->expiry_date->format('j M Y')]"
                                   :figure="StockLedger::qty($row->quantity).' '.$v->product->units->first()?->name" />
                @endforeach
            </x-card-list>
            @if ($rows->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $rows->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection
