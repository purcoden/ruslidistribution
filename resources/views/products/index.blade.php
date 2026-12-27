@extends('layouts.app')

@section('title', 'Products')

@section('content')
@php
    use App\Support\Money;
    $filtered = collect($filters)->except('status')->filter()->isNotEmpty() || ($filters['status'] ?? 'active') !== 'active';
    $priceRange = function ($product) {
        $prices = $product->variants->pluck('price')->map(fn ($p) => (float) $p);
        if ($prices->isEmpty()) return '—';
        [$min, $max] = [$prices->min(), $prices->max()];
        return $min === $max ? Money::format($min) : Money::format($min).' – '.Money::format($max);
    };
    $skuLabel = fn ($product) => $product->variants->count() > 1 ? $product->variants->count().' variants' : ($product->variants->first()?->sku ?? '');
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Products</h1>
            <p class="text-muted">Prices {{ $priceNote ?? 'as entered' }}. Scan a barcode into the search box to open its product.</p>
        </div>
        @if ($canCreate)
            <div class="flex gap-2">
            @can('imports.create')
                <a href="{{ route('imports.show', 'products') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Import</a>
            @endcan
            <a href="{{ route('products.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Add product
            </a>
            </div>
        @endif
    </header>

    <x-section-tabs group="products" active="products.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Product list">
        @php($chips = array_filter([
            'category' => $filters['category'] ? ($categories[$filters['category']] ?? null) : null,
            'brand' => $filters['brand'] ? ($brands[$filters['brand']] ?? null) : null,
            'supplier' => $filters['supplier'] ? ($suppliers[$filters['supplier']] ?? null) : null,
            'type' => $filters['type'] ? \App\Modules\Catalog\Models\Product::TYPES[$filters['type']] : null,
            'status' => $filters['status'] && $filters['status'] !== 'active' ? ucfirst($filters['status']) : null,
        ]))
        <x-filter-sheet :clear-url="route('products.index')" :chips="$chips" :searching="filled($filters['q'])" @scanned="$el.querySelector('#q').value = $event.detail; $el.requestSubmit()" :class="'border-b border-line p-3 '.($suppliers !== null ? 'lg:grid-cols-[minmax(15rem,1fr)_8.5rem_8rem_8.5rem_6.5rem_auto]' : 'lg:grid-cols-[1fr_13rem_11rem_9rem_auto]')">
            <x-slot:search>
                <label for="q" class="mb-1.5 block text-sm font-medium max-lg:sr-only">Search</label>
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                        <input id="q" name="q" type="search" value="{{ $filters['q'] }}" placeholder="Name, SKU or barcode" autocomplete="off" class="h-11 w-full rounded-lg border border-line bg-white pl-9 pr-3 focus:border-brand-600 focus:ring-0">
                    </div>
                    <x-scan-button />
                </div>
            </x-slot:search>
            <x-select name="category" label="Category" placeholder="All categories" :options="$categories" :value="$filters['category']" />
            <x-select name="brand" label="Brand" placeholder="All brands" :options="$brands" :value="$filters['brand']" />
            @if ($suppliers !== null)<x-select name="supplier" label="Supplier" placeholder="All suppliers" :options="$suppliers" :value="$filters['supplier']" />@endif
            <x-select name="status" label="Status" :options="['active' => 'Active', 'archived' => 'Archived', 'all' => 'All']" :value="$filters['status'] ?? 'active'" />
            <x-select name="type" label="Type" placeholder="Any type" :options="\App\Modules\Catalog\Models\Product::TYPES" :value="$filters['type']" class="lg:hidden" />
        </x-filter-sheet>

        @if ($products->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <svg class="size-10 text-line" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8"/></svg>
                <p class="font-semibold">{{ $filtered ? 'No products match your filters' : "No products in {$activeCompany->name} yet" }}</p>
                <p class="text-sm text-muted">{{ $filtered ? 'Try a different search or filter.' : 'Add the first one or import a list.'.($userCompanies->count() > 1 ? ' Each company has its own products: switch company at the top of the menu to see another list.' : '') }}</p>
            </div>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Product</th>
                            <th class="px-4 py-2.5 font-semibold">Category</th>
                            <th class="px-4 py-2.5 font-semibold">Brand</th>
                            @if ($suppliers !== null)<th class="px-4 py-2.5 font-semibold">Supplier</th>@endif
                            <th class="px-4 py-2.5 text-right font-semibold">Price</th>
                            <th class="px-4 py-2.5 font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($products as $product)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-2.5">
                                    <a href="{{ route('products.show', $product) }}" class="flex items-center gap-3">
                                        @include('products.partials.thumb', ['product' => $product, 'size' => 'size-10'])
                                        <span class="min-w-0 leading-tight">
                                            <span class="block font-semibold hover:underline">{{ $product->name }}</span>
                                            <span class="block font-mono text-xs text-muted">{{ $skuLabel($product) }}@if ($product->isService()) · Service @endif</span>
                                        </span>
                                    </a>
                                </td>
                                <td class="px-4 py-2.5 text-muted">{{ $product->category?->fullName() ?? '—' }}</td>
                                <td class="px-4 py-2.5 text-muted">{{ $product->brand?->name ?? '—' }}</td>
                                @if ($suppliers !== null)<td class="px-4 py-2.5 text-muted">{{ $product->supplier?->name ?? '—' }}</td>@endif
                                <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums">{{ $priceRange($product) }}</td>
                                <td class="px-4 py-2.5"><x-status :tone="$product->active ? 'success' : 'neutral'">{{ $product->active ? 'Active' : 'Archived' }}</x-status></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-card-list id="product-cards" label="Products" :paginator="$products">
                @foreach ($products as $product)
                    <x-mobile-card :href="route('products.show', $product)" :title="$product->name" :subtitle="$skuLabel($product)"
                                   :status="$product->active ? null : 'Archived'" :meta="[$product->category?->fullName(), $product->brand?->name, $suppliers !== null ? $product->supplier?->name : null, $product->isService() ? 'Service' : null]"
                                   :figure="$priceRange($product)">
                        <x-slot:media>@include('products.partials.thumb', ['product' => $product, 'size' => 'size-14'])</x-slot:media>
                    </x-mobile-card>
                @endforeach
            </x-card-list>

            @if ($products->hasPages())
                <div class="hidden border-t border-line px-4 py-3 lg:block">{{ $products->links() }}</div>
            @endif
        @endif

        <div class="border-t border-line px-4 py-2.5 text-xs text-muted">{{ number_format($products->total()) }} {{ Str::plural('product', $products->total()) }}</div>
    </section>
</div>
@endsection
