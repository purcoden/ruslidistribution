@extends('layouts.app')

@section('title', 'Purchase suggestions')

@section('content')
@php use App\Modules\Inventory\Support\StockLedger; @endphp
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Purchase suggestions</h1>
        <p class="text-muted">Items in {{ $activeCompany->name }} below their minimum, counting what's already on order. Quantities go up to the maximum when an item has one. Grouped by the supplier they were last ordered from, or the one set on the product.</p>
    </header>

    <x-section-tabs group="purchasing" active="purchasing.suggestions.index" />

    @if ($groups->isEmpty())
        <div class="flex flex-col items-center gap-2 rounded-xl border border-line bg-white px-6 py-16 text-center">
            <p class="font-semibold">Nothing to order</p>
            <p class="text-sm text-muted">Set a minimum per item under Stock → <a href="{{ route('stock.limits') }}" class="underline">Min &amp; max</a> to get suggestions here.</p>
        </div>
    @endif

    @foreach ($groups as $key => $items)
        @php([$supplierId, $locationId] = array_map('intval', explode(':', $key)))
        @php($supplier = $suppliers[$supplierId] ?? null)
        <form method="POST" action="{{ route('purchasing.suggestions.store') }}" class="overflow-hidden rounded-xl border border-line bg-white" x-data="{ count: {{ $items->count() }} }"
              data-loading-text="Drafting order…" data-no-confirm>
            @csrf
            <input type="hidden" name="location_id" value="{{ $locationId }}">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                <div>
                    <h2 class="font-semibold">{{ $supplier?->name ?? 'No supplier yet' }}</h2>
                    <p class="text-[13px] text-muted">For {{ $locations[$locationId] ?? '' }} · {{ $items->count() }} {{ str('item')->plural($items->count()) }}</p>
                </div>
                @if ($canCreate)
                    <div class="flex items-center gap-2">
                        @if ($supplier)
                            <input type="hidden" name="supplier_id" value="{{ $supplier->id }}">
                        @else
                            <label for="supplier-{{ $loop->index }}" class="sr-only">Supplier</label>
                            <select id="supplier-{{ $loop->index }}" name="supplier_id" required class="h-10 rounded-lg border border-line bg-white px-3 text-sm">
                                <option value="">Choose supplier…</option>
                                @foreach ($allSuppliers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                            </select>
                        @endif
                        <button class="min-h-10 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50" :disabled="!count">Create order</button>
                    </div>
                @endif
            </div>
            <ul class="divide-y divide-line">
                @foreach ($items as $s)
                    @php($unit = $s->variant->product->units->first()?->name)
                    <li>
                        <label class="flex items-center gap-3 px-4 py-3">
                            @if ($canCreate)<input type="checkbox" name="variants[]" value="{{ $s->variant->id }}" checked @change="count += $event.target.checked ? 1 : -1" class="size-5 rounded border-line text-brand-600">@endif
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium">{{ $s->variant->product->name }}@if ($s->variant->options) · {{ implode(' / ', $s->variant->options) }}@endif</span>
                                <span class="block text-[13px] text-muted"><span class="font-mono">{{ $s->variant->sku }}</span> · on hand {{ StockLedger::qty($s->on_hand) }} · minimum {{ StockLedger::qty($s->minimum) }}@if ($s->maximum) · maximum {{ StockLedger::qty($s->maximum) }} @endif @if ($s->on_order > 0) · on order {{ StockLedger::qty($s->on_order) }}@endif</span>
                            </span>
                            <span class="shrink-0 text-right"><span class="block font-bold tabular-nums">{{ StockLedger::qty($s->need) }}</span><span class="block text-[11px] text-muted">{{ $unit }} needed</span></span>
                        </label>
                    </li>
                @endforeach
            </ul>
        </form>
    @endforeach
</div>
@endsection
