@extends('layouts.app')

@section('title', $product->name)

@section('content')
@php
    use App\Support\Money;
    $user = auth()->user();
    $baseUnit = $product->units->first();
    $unitName = fn ($id) => $product->units->firstWhere('id', $id)?->name;
@endphp
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('products.index') }}" class="text-sm text-muted underline">← Products</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $product->name }}</h1>
            <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted">
                @unless ($product->active)<x-status tone="neutral">Archived</x-status>@endunless
                <span>{{ \App\Modules\Catalog\Models\Product::TYPES[$product->type] }}</span>
                @if ($product->category)<span aria-hidden="true">·</span><span>{{ $product->category->fullName() }}</span>@endif
                @if ($product->brand)<span aria-hidden="true">·</span><span>{{ $product->brand->name }}</span>@endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('products.update')
                <a href="{{ route('products.edit', $product) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Edit</a>
            @endcan
            @if (! $product->isService() && auth()->user()->can('labels.view'))
                <a href="{{ route('labels.print', ['variant' => $product->variants->pluck('id')->all()]) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Print labels</a>
            @endif
            @can('products.create')
                <a href="{{ route('products.create', ['from' => $product->id]) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Duplicate</a>
            @endcan
            @can('products.delete')
                @if ($product->active)
                    <form method="POST" action="{{ route('products.archive', $product) }}" data-confirm-title="Archive {{ e($product->name) }}?" data-confirm-message="It won't show in lists or sales screens. You can restore it later." data-confirm-ok="Archive" data-danger data-loading-text="Archiving…">@csrf
                        <button class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold text-red-700 hover:bg-canvas">Archive</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('products.restore', $product) }}" data-confirm-title="Restore {{ e($product->name) }}?" data-confirm-ok="Restore" data-loading-text="Restoring…">@csrf
                        <button class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Restore</button>
                    </form>
                @endif
            @endcan
        </div>
    </header>

    <div class="grid gap-5 lg:grid-cols-[18rem_1fr]">
        <div class="flex flex-col gap-3">
            @if ($product->photos->isNotEmpty())
                <div x-data="{ current: @js($product->photos->first()->url()) }" class="flex flex-col gap-2">
                    <img :src="current" src="{{ $product->photos->first()->url() }}" alt="{{ $product->name }}" class="aspect-square w-full rounded-xl border border-line bg-white object-contain">
                    @if ($product->photos->count() > 1)
                        <div class="flex gap-2 overflow-x-auto">
                            @foreach ($product->photos as $photo)
                                <button type="button" @click="current = @js($photo->url())" class="shrink-0 rounded-lg border-2" :class="current === @js($photo->url()) ? 'border-brand-600' : 'border-transparent'" aria-label="Show photo {{ $loop->iteration }}">
                                    <img src="{{ $photo->url() }}" alt="" loading="lazy" class="size-14 rounded-md object-cover">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @else
                <div class="flex aspect-square w-full items-center justify-center rounded-xl border border-dashed border-line bg-white text-sm text-muted max-lg:hidden">No photo</div>
            @endif

            <dl class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl border border-line bg-white p-4 text-sm lg:grid-cols-1">
                <div><dt class="text-xs text-muted">Tax code</dt><dd class="font-medium">{{ $product->taxCode?->name }} ({{ $product->taxCode?->rateLabel() }})</dd></div>
                <div><dt class="text-xs text-muted">Units</dt><dd class="font-medium">{{ $product->units->map(fn ($u) => $u->isBase() ? $u->name : "{$u->name} = {$u->factor} {$baseUnit?->name}")->join(', ') }}</dd></div>
                @unless ($product->isService())
                    <div><dt class="text-xs text-muted">Expiry tracking</dt><dd class="font-medium">{{ $product->track_expiry ? 'Batch & expiry date' : 'Off' }}</dd></div>
                @endunless
                <div><dt class="text-xs text-muted">Added</dt><dd class="font-medium">{{ $product->created_at->format('j M Y') }}</dd></div>
            </dl>
        </div>

        <div class="flex min-w-0 flex-col gap-5">
            @if ($product->description)
                <section class="rounded-xl border border-line bg-white p-4">
                    <h2 class="mb-1 text-sm font-semibold">Description</h2>
                    <p class="whitespace-pre-line text-sm text-ink/80">{{ $product->description }}</p>
                </section>
            @endif

            <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="sku-title">
                <div class="flex items-baseline justify-between gap-3 border-b border-line px-4 py-3">
                    <h2 id="sku-title" class="font-semibold">{{ $product->has_variants ? 'Variants' : 'SKU' }}</h2>
                    <span class="text-xs text-muted">Prices {{ $priceNote ?? 'as entered' }}</span>
                </div>
                <ul class="divide-y divide-line">
                    @foreach ($product->variants as $variant)
                        <li class="px-4 py-3.5">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    @if ($product->has_variants)<p class="font-semibold">{{ $variant->optionLabel() }}</p>@endif
                                    <p class="font-mono text-[13px] text-muted">{{ $variant->sku }}</p>
                                </div>
                                <p class="text-right">
                                    <span class="block text-lg font-bold tabular-nums">{{ Money::format($variant->price) }}</span>
                                    <span class="block text-[11px] text-muted">per {{ $baseUnit?->name }}</span>
                                </p>
                            </div>
                            <dl class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-[13px]">
                                @if ($canSeeCosts)
                                    <div class="flex gap-1.5"><dt class="text-muted">Average cost</dt><dd class="font-medium tabular-nums">{{ $variant->average_cost !== null ? Money::cost($variant->average_cost) : '—' }}</dd></div>
                                    @if ($variant->initial_cost !== null)<div class="flex gap-1.5"><dt class="text-muted">Initial cost</dt><dd class="font-medium tabular-nums">{{ Money::cost($variant->initial_cost) }}</dd></div>@endif
                                @endif
                                @if ($variant->contentLabel())<div class="flex gap-1.5"><dt class="text-muted">Content</dt><dd class="font-medium">{{ $variant->contentLabel() }}</dd></div>@endif
                                @if ($variant->weight_kg !== null)<div class="flex gap-1.5"><dt class="text-muted">Weight</dt><dd class="font-medium">{{ rtrim(rtrim(number_format($variant->weight_kg, 3), '0'), '.') }} kg</dd></div>@endif
                                @if ($variant->length_cm !== null && $variant->width_cm !== null && $variant->height_cm !== null)
                                    <div class="flex gap-1.5"><dt class="text-muted">Size</dt><dd class="font-medium">{{ collect([$variant->length_cm, $variant->width_cm, $variant->height_cm])->map(fn ($n) => rtrim(rtrim(number_format($n, 1), '0'), '.'))->join(' × ') }} cm</dd></div>
                                @endif
                            </dl>
                            @if ($stock !== null && $product->type === 'stock')
                                @php($here = $stock->get($variant->id, collect()))
                                <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px]">
                                    <span class="text-muted">Stock</span>
                                    @forelse ($here as $level)
                                        <span><span class="font-semibold tabular-nums">{{ \App\Modules\Inventory\Support\StockLedger::qty($level->quantity) }}</span> <span class="text-muted">{{ $level->location->name }}</span></span>
                                    @empty
                                        <span class="font-medium">None</span>
                                    @endforelse
                                    <a href="{{ route('stock.card', $variant) }}" class="font-semibold text-brand-700 underline">Stock card</a>
                                </div>
                            @endif
                            @if ($variant->barcodes->isNotEmpty())
                                <ul class="mt-2 flex flex-wrap gap-2" aria-label="Barcodes">
                                    @foreach ($variant->barcodes->sortBy(fn ($b) => $product->units->search(fn ($u) => $u->id === $b->unit_id)) as $barcode)
                                        <li class="flex items-center gap-1.5 rounded-md bg-canvas px-2 py-1 text-xs">
                                            <span class="text-muted">{{ $unitName($barcode->unit_id) }}</span>
                                            <span class="select-all font-mono font-medium">{{ $barcode->code }}</span>
                                            @if ($barcode->internal)<span class="text-[10px] uppercase tracking-wide text-muted" title="Generated by the system for items without a factory barcode">internal</span>@endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>

            @if ($levelPrices)
                <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="levels-title">
                    <div class="flex items-baseline justify-between gap-3 border-b border-line px-4 py-3">
                        <h2 id="levels-title" class="font-semibold">Prices by level</h2>
                        <a href="{{ route('settings.price-levels.index') }}" class="text-xs font-semibold text-brand-700 underline">Price levels</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                                <tr>
                                    <th class="px-4 py-2 font-semibold">Item</th>
                                    <th class="px-4 py-2 text-right font-semibold">Base</th>
                                    @foreach ($levelPrices['levels'] as $level)<th class="whitespace-nowrap px-4 py-2 text-right font-semibold">{{ $level->name }}</th>@endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($levelPrices['rows'] as $row)
                                    <tr>
                                        <td class="px-4 py-2.5">
                                            <span class="block whitespace-nowrap font-medium">{{ $row['unit']->name }}@if ($row['unit']->factor > 1) <span class="text-muted">× {{ $row['unit']->factor }}</span>@endif</span>
                                            @if ($product->has_variants)<span class="block font-mono text-xs text-muted">{{ $row['variant']->sku }}</span>@endif
                                        </td>
                                        <td class="px-4 py-2.5 text-right tabular-nums text-muted">{{ Money::format($row['base']) }}</td>
                                        @foreach ($levelPrices['levels'] as $level)
                                            @php($quote = $row['prices'][$level->id])
                                            <td class="px-4 py-2.5 text-right tabular-nums" title="{{ $quote->label() }}">
                                                <span @class(['font-semibold' => $quote->source === 'level', 'text-muted' => $quote->source === 'base'])>{{ Money::format($quote->price) }}</span>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="border-t border-line px-4 py-2.5 text-xs text-muted">Bold: the item’s own price in that level. Customers with a special price pay that instead.</p>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
