@extends('layouts.app')

@section('title', 'Min & max stock')

@section('content')
@php
    use App\Modules\Inventory\Models\VariantLocation;
    use App\Modules\Inventory\Support\StockLedger;
    $statusOptions = ['unset' => 'No limits yet', 'low' => 'Below minimum', 'over' => 'Above maximum'];
    $labels = ['out' => ['Out', 'danger'], 'low' => ['Low', 'warning'], 'over' => ['Over', 'info']];
@endphp
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Min & max stock</h1>
        <p class="text-muted">Below the minimum or above the maximum, staff get an email. Quantities are in each item's base unit.
            @can('pricing.view')<a href="{{ route('settings.emails') }}" class="underline">Who gets it</a>@endcan</p>
    </header>

    <x-section-tabs group="stock" active="stock.limits" />

    @if (! $locationId)
        <p class="rounded-xl border border-line bg-white px-5 py-10 text-center text-muted">Add a location first.</p>
    @else
    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Limits at {{ $locations[$locationId] }}">
        @php
            $chips = array_filter(['category' => $filters['category'] ? ($categories[$filters['category']] ?? null) : null, 'status' => $filters['status'] ? $statusOptions[$filters['status']] : null, 'location' => $filters['location'] ? $locations[$locationId] : null]);
        @endphp
        <x-filter-sheet :clear-url="route('stock.limits')" :chips="$chips" :searching="filled($filters['q'])" class="border-b border-line p-3 lg:grid-cols-[1fr_11rem_11rem_10rem_auto]">
            <x-slot:search>
                <label for="q" class="mb-1.5 block text-sm font-medium max-lg:sr-only">Search</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] }}" placeholder="Name or SKU" autocomplete="off" class="h-11 w-full rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
            </x-slot:search>
            <x-select name="location" label="Location" :options="$locations" :value="$locationId" />
            <x-select name="category" label="Category" placeholder="All categories" :options="$categories" :value="$filters['category']" />
            <x-select name="status" label="Status" placeholder="Any status" :options="$statusOptions" :value="$filters['status']" />
        </x-filter-sheet>

        @if ($canUpdate)
            <details class="border-b border-line" @if ($errors->hasAny(['min', 'max', 'fill_category'])) open @endif>
                <summary class="flex min-h-11 cursor-pointer items-center px-4 text-sm font-semibold text-brand-700">Set items without limits in one go</summary>
                <form method="POST" action="{{ route('stock.limits.fill', $locationId) }}" class="grid grid-cols-2 items-start gap-4 px-4 pb-4 pt-1 sm:grid-cols-[8rem_8rem_1fr_auto]" data-no-confirm data-loading-text="Setting limits…" data-error-title="Check the limits">
                    @csrf
                    <x-field name="min" label="Minimum" type="number" min="0" step="0.001" inputmode="decimal" required />
                    <x-field name="max" label="Maximum" type="number" min="0" step="0.001" inputmode="decimal" placeholder="None" />
                    <x-select name="fill_category" label="Category" placeholder="All items" :options="$categories" class="max-sm:col-span-2" />
                    <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold max-sm:col-span-2 sm:mt-[1.65rem]">Fill empty ones</button>
                </form>
            </details>
        @endif

        @if ($variants->isEmpty())
            <p class="px-6 py-14 text-center text-muted">Nothing matches your filters.</p>
        @else
            <form method="POST" action="{{ route('stock.limits.update', $locationId) }}" data-no-confirm data-loading-text="Saving limits…" data-error-title="Check the limits">
                @csrf @method('PUT')
                <div class="hidden grid-cols-[1fr_7rem_7rem_7rem] gap-4 bg-canvas/60 px-4 py-2.5 text-xs font-semibold uppercase tracking-wide text-muted sm:grid" aria-hidden="true"><span>Item</span><span class="text-right">On hand</span><span>Minimum</span><span>Maximum</span></div>
                <ul class="divide-y divide-line">
                    @foreach ($variants as $variant)
                        @php
                            $name = $variant->product->name.($variant->options ? ' · '.implode(' / ', $variant->options) : '');
                            $state = VariantLocation::state((float) $variant->on_hand, $variant->min_quantity, $variant->max_quantity);
                            $error = $errors->first("limits.{$variant->id}.min") ?: $errors->first("limits.{$variant->id}.max");
                        @endphp
                        <li class="grid grid-cols-2 items-center gap-x-4 gap-y-2 px-4 py-3 sm:grid-cols-[1fr_7rem_7rem_7rem]">
                            <div class="min-w-0 max-sm:col-span-2">
                                <a href="{{ route('stock.card', $variant) }}" class="font-medium hover:underline">{{ $name }}</a>
                                <p class="text-[13px] text-muted"><span class="font-mono">{{ $variant->sku }}</span><span class="sm:hidden"> · {{ StockLedger::qty($variant->on_hand) }} {{ $variant->product->units->first()?->name }} on hand</span>@if ($state)<x-status :tone="$labels[$state][1]" class="ml-2">{{ $labels[$state][0] }}</x-status>@endif</p>
                            </div>
                            <p class="text-right text-sm tabular-nums max-sm:hidden">{{ StockLedger::qty($variant->on_hand) }} <span class="text-xs text-muted">{{ $variant->product->units->first()?->name }}</span></p>
                            @foreach (['min' => 'Minimum', 'max' => 'Maximum'] as $key => $label)
                                @php
                                    $value = $variant->{$key.'_quantity'};
                                @endphp
                                <label class="flex flex-col gap-1">
                                    <span class="text-xs text-muted sm:sr-only">{{ $label }}<span class="sr-only"> for {{ $name }}</span></span>
                                    <input type="number" name="limits[{{ $variant->id }}][{{ $key }}]" value="{{ old("limits.{$variant->id}.{$key}", $value !== null ? (float) $value : '') }}" min="0" step="0.001" inputmode="decimal" placeholder="—" @disabled(! $canUpdate)
                                           class="h-11 w-full rounded-lg border px-3 tabular-nums focus:border-brand-600 focus:ring-0 {{ $errors->has("limits.{$variant->id}.{$key}") ? 'border-red-500' : 'border-line' }}">
                                </label>
                            @endforeach
                            @if ($error)<p class="col-span-full text-sm text-red-600" role="alert">{{ $error }}</p>@endif
                        </li>
                    @endforeach
                </ul>
                @if ($canUpdate)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3">
                        <p class="text-[13px] text-muted">Save before you go to the next page.</p>
                        <button class="min-h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700">Save limits</button>
                    </div>
                @endif
            </form>
            @if ($variants->hasPages())<div class="border-t border-line px-4 py-3">{{ $variants->links() }}</div>@endif
        @endif
    </section>
    @endif
</div>
@endsection
