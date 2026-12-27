@extends('layouts.app')

@section('title', $supplier->name)

@section('content')
@php use App\Support\Money; @endphp
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('suppliers.index') }}" class="text-sm text-muted underline">← Suppliers</a>
            <h1 class="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight">{{ $supplier->name }} @unless ($supplier->active)<x-status>Inactive</x-status>@endunless</h1>
            <p class="text-muted"><span class="font-mono">{{ $supplier->code }}</span>@if ($supplier->abn) · ABN {{ $supplier->formattedAbn() }}@endif · {{ $supplier->isLocal() ? 'Local' : $supplier->countryName() }} · {{ $supplier->currency }}</p>
        </div>
        <div class="flex gap-2">
            @if ($canUpdate)<a href="{{ route('suppliers.edit', $supplier) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Edit</a>@endif
            @if ($canOrder)<a href="{{ route('purchasing.orders.create', ['supplier' => $supplier->id]) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">New order</a>@endif
        </div>
    </header>

    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-3">
        <div><dt class="text-muted">Contact</dt><dd class="font-medium">{{ $supplier->contact_name ?: '—' }}</dd></div>
        <div><dt class="text-muted">Email</dt><dd class="font-medium break-all">@if ($supplier->email)<a href="mailto:{{ $supplier->email }}" class="underline">{{ $supplier->email }}</a>@else — @endif</dd></div>
        <div><dt class="text-muted">Phone</dt><dd class="font-medium">{{ $supplier->phone ?: '—' }}</dd></div>
        <div class="sm:col-span-2"><dt class="text-muted">Address</dt><dd class="font-medium">{{ implode(', ', $supplier->addressLines()) ?: '—' }}</dd></div>
        <div><dt class="text-muted">Payment terms</dt><dd class="font-medium">{{ $supplier->payment_terms_days ? $supplier->payment_terms_days.' days' : 'On order' }}</dd></div>
        @if ($productCount !== null)<div><dt class="text-muted">Products</dt><dd class="font-medium">@if ($productCount)<a href="{{ route('products.index', ['supplier' => $supplier->id]) }}" class="underline">{{ number_format($productCount) }} {{ str('product')->plural($productCount) }}</a>@else None yet @endif</dd></div>@endif
        @if ($supplier->notes)<div class="sm:col-span-3"><dt class="text-muted">Notes</dt><dd class="whitespace-pre-line">{{ $supplier->notes }}</dd></div>@endif
    </dl>

    @if ($openOrders !== null)
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="open-title">
            <h2 id="open-title" class="border-b border-line px-4 py-3 font-semibold">Open orders <span class="text-sm font-normal text-muted">· {{ $openOrders->count() }}</span></h2>
            @if ($openOrders->isEmpty())
                <p class="px-4 py-8 text-center text-sm text-muted">No open orders.</p>
            @else
                <x-card-list id="open-orders" label="Open orders" everywhere>
                    @foreach ($openOrders as $o)
                        <x-mobile-card :href="route('purchasing.orders.show', $o)" :title="$o->number" :subtitle="$o->location->name.($o->expected_date ? ' · expected '.$o->expected_date->format('j M') : '')"
                                       :status="$o->statusLabel()" :tone="$o->statusTone()" :figure="Money::format($o->total, $o->currency)" />
                    @endforeach
                </x-card-list>
            @endif
        </section>
    @endif

    @if ($prices !== null)
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="price-title">
            <h2 id="price-title" class="border-b border-line px-4 py-3 font-semibold">Last prices <span class="text-sm font-normal text-muted">· from approved orders</span></h2>
            @if ($prices->isEmpty())
                <p class="px-4 py-8 text-center text-sm text-muted">Nothing ordered yet.</p>
            @else
                <ul class="divide-y divide-line text-sm">
                    @foreach ($prices as $p)
                        <li class="flex items-center justify-between gap-4 px-4 py-2.5">
                            <span class="min-w-0">
                                <span class="block truncate font-medium">{{ $p->variant->product->name }}@if ($p->variant->options) · {{ implode(' / ', $p->variant->options) }}@endif</span>
                                <span class="font-mono text-xs text-muted">{{ $p->variant->sku }}@if ($p->supplier_sku) · their code {{ $p->supplier_sku }}@endif</span>
                            </span>
                            <span class="shrink-0 text-right">
                                <span class="block font-semibold tabular-nums">{{ Money::format($p->last_price, $p->last_currency ?? 'AUD', (float) $p->last_price == round((float) $p->last_price, 2) ? 2 : 4) }}<span class="font-normal text-muted"> / {{ $p->unit?->name ?? 'unit' }}</span></span>
                                <span class="block text-xs text-muted">{{ $p->last_ordered_at?->format('j M Y') }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
</div>
@endsection
