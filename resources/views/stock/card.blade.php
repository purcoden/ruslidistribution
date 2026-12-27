@extends('layouts.app')

@section('title', 'Stock card · '.$variant->sku)

@section('content')
@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
    $title = $variant->product->name.($variant->options ? ' · '.implode(' / ', $variant->options) : '');
    $documentUrl = fn ($m) => match ($m->document_type) {
        'transfer' => route('stock.transfers.show', $m->document_id),
        'adjustment' => route('stock.adjustments.show', $m->document_id),
        'count' => route('stock.counts.show', $m->document_id),
        default => null,
    };
@endphp
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header>
        <a href="{{ route('stock.index') }}" class="text-sm text-muted underline">← Stock</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $title }}</h1>
        <p class="text-muted"><span class="font-mono">{{ $variant->sku }}</span> · {{ $variant->company->name }} · in {{ $unit }}
            @can('products.view') · <a href="{{ route('products.show', $variant->product_id) }}" class="underline">Product</a>@endcan
        </p>
    </header>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="loc-title">
        <h2 id="loc-title" class="border-b border-line px-4 py-3 font-semibold">By location</h2>
        <ul class="divide-y divide-line">
            @foreach ($locations as $location)
                @php($setting = $settings[$location->id] ?? null)
                <li class="grid gap-3 px-4 py-3.5 sm:grid-cols-[1fr_auto] sm:items-center" x-data="{ edit: false }">
                    <div class="flex items-baseline justify-between gap-3 sm:justify-start">
                        <div>
                            <p class="font-semibold">{{ $location->name }}</p>
                            <p class="text-[13px] text-muted">
                                {{ $setting?->bin_id ? 'Bin '.$location->bins->firstWhere('id', $setting->bin_id)?->code : 'No bin' }} ·
                                {{ $setting?->min_quantity !== null ? 'Minimum '.StockLedger::qty($setting->min_quantity) : 'No minimum' }} ·
                                {{ $setting?->max_quantity !== null ? 'Maximum '.StockLedger::qty($setting->max_quantity) : 'No maximum' }}
                            </p>
                        </div>
                        <p class="text-right sm:ml-6"><span class="text-xl font-bold tabular-nums">{{ StockLedger::qty($levels[$location->id] ?? 0) }}</span> <span class="text-xs text-muted">{{ $unit }}</span></p>
                    </div>
                    @if ($canUpdate)
                        <button type="button" @click="edit = !edit" class="justify-self-start text-sm font-semibold text-brand-700 sm:justify-self-end" :aria-expanded="edit">Bin & limits</button>
                        <form x-show="edit" x-cloak method="POST" action="{{ route('stock.settings', [$variant, $location]) }}" class="grid grid-cols-2 gap-3 sm:col-span-2 sm:grid-cols-[12rem_9rem_9rem_auto] sm:items-end" data-no-confirm data-loading-text="Saving…">
                            @csrf @method('PUT')
                            <label class="flex flex-col gap-1 text-sm max-sm:col-span-2">
                                <span class="font-medium">Bin</span>
                                <select name="bin_id" class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                                    <option value="">No bin</option>
                                    @foreach ($location->bins as $bin)<option value="{{ $bin->id }}" @selected($setting?->bin_id === $bin->id)>{{ $bin->code }}</option>@endforeach
                                </select>
                            </label>
                            <label class="flex flex-col gap-1 text-sm">
                                <span class="font-medium">Minimum ({{ $unit }})</span>
                                <input type="number" name="min_quantity" value="{{ $setting?->min_quantity !== null ? StockLedger::qty($setting->min_quantity) : '' }}" min="0" step="0.001" inputmode="decimal" class="h-11 rounded-lg border border-line px-3 focus:border-brand-600 focus:ring-0">
                            </label>
                            <label class="flex flex-col gap-1 text-sm">
                                <span class="font-medium">Maximum ({{ $unit }})</span>
                                <input type="number" name="max_quantity" value="{{ $setting?->max_quantity !== null ? StockLedger::qty($setting->max_quantity) : '' }}" min="0" step="0.001" inputmode="decimal" class="h-11 rounded-lg border border-line px-3 focus:border-brand-600 focus:ring-0">
                            </label>
                            <button class="col-span-2 min-h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white sm:col-span-1">Save</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    @if ($batches->isNotEmpty())
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="batch-title">
            <h2 id="batch-title" class="border-b border-line px-4 py-3 font-semibold">Batches in stock</h2>
            <ul class="divide-y divide-line text-sm">
                @foreach ($batches as $b)
                    <li class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <span><span class="font-medium">{{ $b->batch->label() }}</span> <span class="text-muted">· {{ $b->location->name }}</span></span>
                        <span class="font-semibold tabular-nums">{{ StockLedger::qty($b->quantity) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="mov-title">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
            <h2 id="mov-title" class="font-semibold">Movements</h2>
            <form method="GET" class="flex items-center gap-2">
                <label for="location" class="sr-only">Location</label>
                <select id="location" name="location" onchange="this.form.requestSubmit()" class="h-10 rounded-lg border border-line bg-white px-3 text-sm focus:border-brand-600 focus:ring-0">
                    <option value="">All locations</option>
                    @foreach ($locations as $location)<option value="{{ $location->id }}" @selected((int) $filters['location'] === $location->id)>{{ $location->name }}</option>@endforeach
                </select>
            </form>
        </div>
        @if ($movements->isEmpty())
            <p class="px-4 py-10 text-center text-sm text-muted">No movements yet.</p>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Date</th>
                            <th class="px-4 py-2.5 font-semibold">Movement</th>
                            <th class="px-4 py-2.5 font-semibold">Location</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Qty</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Balance</th>
                            @if ($canSeeCosts)<th class="px-4 py-2.5 text-right font-semibold">Unit cost</th><th class="px-4 py-2.5 text-right font-semibold">Value</th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($movements as $m)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted" title="{{ $m->created_at->format('j M Y, g:i a') }}">{{ $m->created_at->format('j M Y') }}</td>
                                <td class="px-4 py-2.5">
                                    <div class="font-medium">{{ $m->typeLabel() }}</div>
                                    <div class="text-xs text-muted">
                                        @if ($url = $documentUrl($m))<a href="{{ $url }}" class="font-mono underline">{{ $m->document_number }}</a>@else<span class="font-mono">{{ $m->document_number }}</span>@endif
                                        @if ($m->batch) · {{ $m->batch->label() }}@endif @if ($m->user) · {{ $m->user->name }}@endif
                                    </div>
                                </td>
                                <td class="px-4 py-2.5 text-muted">{{ $m->location->name }}</td>
                                <td @class(['whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums', 'text-emerald-700' => $m->quantity > 0, 'text-red-700' => $m->quantity < 0])>{{ $m->quantity > 0 ? '+' : '' }}{{ StockLedger::qty($m->quantity) }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ StockLedger::qty($m->balance_after) }}</td>
                                @if ($canSeeCosts)
                                    <td class="px-4 py-2.5 text-right tabular-nums text-muted">{{ Money::cost($m->unit_cost) }}</td>
                                    <td class="px-4 py-2.5 text-right tabular-nums">{{ Money::format($m->value) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-card-list id="movement-cards" label="Movements" :paginator="$movements">
                @foreach ($movements as $m)
                    <x-mobile-card :href="$documentUrl($m)" :title="$m->typeLabel()" :subtitle="$m->document_number.' · '.$m->location->name"
                                   :meta="[$m->created_at->format('j M Y, g:i a'), $m->batch?->label(), $m->user?->name, 'Balance '.StockLedger::qty($m->balance_after)]"
                                   :figure="($m->quantity > 0 ? '+' : '').StockLedger::qty($m->quantity)" :figure-label="$canSeeCosts ? Money::format($m->value) : null" />
                @endforeach
            </x-card-list>
            @if ($movements->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $movements->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection
