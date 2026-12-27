@extends('layouts.app')

@php use App\Support\Money; @endphp
@section('title', 'Web store')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Settings</h1>
        <p class="text-muted">For {{ $company->name }}. Each company keeps its own settings.</p>
    </header>

    <x-section-tabs group="settings" active="settings.store" />

    @unless ($isStoreCompany)
        <p class="rounded-lg border border-line bg-white px-4 py-3 text-sm">This company has no online shop. The shops are <a href="{{ route('store.app') }}" class="font-semibold underline">/{{ config('store.path') }}</a>, <a href="{{ route('furniture.app') }}" class="font-semibold underline">/{{ config('store.furniture.path') }}</a> and <a href="{{ route('grocery.app') }}" class="font-semibold underline">/{{ config('store.grocery.path') }}</a>; these settings only apply to a company that runs one.</p>
    @endunless

    <section class="rounded-xl border border-line bg-white" aria-labelledby="delivery-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="delivery-title" class="font-semibold">Delivery and pick-up</h2>
            <p class="text-sm text-muted">Your own team delivers; customers can also pick up for free. Each address of an order is one delivery, with its own fee.</p>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.store.update') }}" class="grid gap-6 p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the details">
                @csrf @method('PUT')
                <div class="sm:max-w-xs">
                    <x-field name="delivery_fee" label="Delivery fee ($)" type="number" min="0" step="0.01" inputmode="decimal" :value="$company->delivery_fee" placeholder="Free" hint="GST included. Empty: always free." />
                </div>
                <fieldset class="grid gap-4">
                    <legend class="mb-1 text-sm font-semibold">Free delivery</legend>
                    <p class="text-sm text-muted">Fill in the rules you want. An empty one isn't used.</p>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-field name="free_delivery_km" label="Within (km)" type="number" min="1" step="1" inputmode="numeric" :value="$company->free_delivery_km" placeholder="e.g. 25" hint="In a straight line." />
                        <x-field name="free_delivery_min_qty" :label="$company->isWholesale() ? 'From (cartons)' : 'From (items)'" type="number" min="1" step="1" inputmode="numeric" :value="$company->free_delivery_min_qty" placeholder="e.g. 5" :hint="$company->isWholesale() ? 'Loose packs count as part of a carton.' : 'Pieces going to one address.'" />
                        <x-field name="free_delivery_over" label="From ($)" type="number" min="0" step="0.01" inputmode="decimal" :value="$company->free_delivery_over" placeholder="e.g. 300" :hint="'Goods '.($company->prices_include_gst ? 'with' : 'before').' GST.'" />
                    </div>
                    <x-select name="free_delivery_match" label="A delivery is free when it meets" required :options="\App\Modules\Sales\Support\DeliveryRules::MATCH" :value="$company->free_delivery_match ?? 'any'" />
                    <div class="grid gap-4 sm:grid-cols-[1fr_9rem]">
                        <x-field name="delivery_from_suburb" label="Deliveries start in (suburb)" :value="$company->delivery_from_suburb" :placeholder="$company->suburb ?? 'e.g. Parramatta'" hint="Empty: the company's address." />
                        <x-field name="delivery_from_postcode" label="Postcode" inputmode="numeric" maxlength="4" :value="$company->delivery_from_postcode" :placeholder="$company->postcode ?? '2150'" />
                    </div>
                    @if ($company->free_delivery_km && ! $originKnown)
                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">The distance rule isn't working yet: fill in where deliveries start.</p>
                    @endif
                    @if ($freeDelivery)<p class="text-sm"><span class="text-muted">Customers read:</span> “{{ $freeDelivery }}”</p>
                    @elseif (! (float) $company->delivery_fee)<p class="text-sm text-muted">These rules start to matter once there is a delivery fee.</p>@endif
                </fieldset>
                <div class="border-t border-line pt-5 sm:max-w-xs">
                    <x-field name="pos_max_discount" label="Cashier discount limit (%)" type="number" min="0" max="100" step="0.01" inputmode="decimal" required :value="(float) $company->pos_max_discount" hint="Above this needs order approval rights." />
                </div>
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save</button></div>
            </form>
        @else
            <dl class="grid gap-3 p-5 text-sm sm:grid-cols-3">
                <div><dt class="text-muted">Delivery fee (GST included)</dt><dd class="font-medium">{{ (float) $company->delivery_fee ? Money::format($company->delivery_fee) : 'Free' }}</dd></div>
                <div><dt class="text-muted">Free delivery</dt><dd class="font-medium">{{ $freeDelivery ?? '—' }}</dd></div>
                <div><dt class="text-muted">Cashier discount limit</dt><dd class="font-medium">{{ (float) $company->pos_max_discount }}%</dd></div>
            </dl>
        @endif
    </section>

    <section class="rounded-xl border border-line bg-white" aria-labelledby="points-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="points-title" class="font-semibold">Points</h2>
            <p class="text-sm text-muted">Customers get points when they register and use them for a discount on goods in the web store. Points can't be exchanged for cash; the store says so.</p>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.store.points') }}" class="grid gap-4 p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the points">
                @csrf @method('PUT')
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="points_per_dollar" label="Points for $1 off" type="number" min="1" step="1" inputmode="numeric" :value="$company->points_per_dollar" placeholder="Off" hint="Empty: this store has no points." />
                    <x-field name="points_signup" label="Points for registering" type="number" min="0" step="1" inputmode="numeric" required :value="$company->points_signup" :hint="$company->points_per_dollar && $company->points_signup ? 'Worth '.Money::format(\App\Modules\Sales\Support\Points::worth($company, $company->points_signup)).'.' : 'New accounts only.'" />
                    <x-field name="points_min_redeem" label="Fewest points to use at once" type="number" min="0" step="1" inputmode="numeric" required :value="$company->points_min_redeem" />
                    <x-field name="points_max_percent" label="Most points can take off (%)" type="number" min="1" max="100" step="1" inputmode="numeric" required :value="$company->points_max_percent" hint="Of the goods in an order. Delivery is always paid." />
                </div>
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save points</button></div>
            </form>
        @else
            <p class="p-5 text-sm">{{ $company->points_per_dollar ? "{$company->points_per_dollar} points take $1 off. New accounts get {$company->points_signup}." : 'This store has no points.' }}</p>
        @endif
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="promos-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="promos-title" class="font-semibold">Promo codes</h2>
            <p class="text-sm text-muted">A percentage off the goods of a web order. The code that ends soonest is shown on the store's home page with a countdown.</p>
        </div>
        @if ($promos->isEmpty())
            <p class="px-5 py-4 text-sm text-muted">No promo codes yet.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($promos as $promo)
                    @php
                        $expired = $promo->valid_until && $promo->valid_until->copy()->endOfDay()->isPast();
                        $usedUp = $promo->max_uses !== null && $promo->used_count >= $promo->max_uses;
                        $status = ! $promo->active ? 'Off' : ($expired ? 'Expired' : ($usedUp ? 'Used up' : 'Active'));
                        $meta = collect([
                            $promo->min_subtotal ? 'From '.Money::format($promo->min_subtotal) : null,
                            $promo->valid_until ? 'Until '.$promo->valid_until->format('j M Y') : null,
                            $promo->used_count.($promo->max_uses ? ' of '.$promo->max_uses : '').' used',
                        ])->filter()->values()->all();
                    @endphp
                    <x-mobile-card :href="$canUpdate ? route('settings.store.promos.edit', $promo) : null" :title="$promo->code" :subtitle="$promo->label()"
                                   :status="$status" :tone="$status === 'Active' ? 'success' : 'neutral'" :meta="$meta" />
                @endforeach
            </ul>
        @endif
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.store.promos.store') }}" class="grid gap-4 border-t border-line p-5" data-no-confirm data-loading-text="Adding…" data-error-title="Check the promo code">
                @csrf
                <h3 class="text-sm font-semibold">Add a promo code</h3>
                @include('settings.partials.promo-fields', ['promo' => null])
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Add promo code</button></div>
            </form>
        @endif
    </section>
    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="sales-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="sales-title" class="font-semibold">Products on sale</h2>
            <p class="text-sm text-muted">A percentage off a product's price for some days, on the web shop, the cashier and orders. The shop lists them on its promo page with the old price crossed out.</p>
        </div>
        @if ($sales->isEmpty())
            <p class="px-5 py-4 text-sm text-muted">No products on sale.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($sales as $product)
                    @php
                        $live = $product->salePercentOn() !== null;
                        $ended = $product->sale_ends_on && $product->sale_ends_on->isBefore(today());
                        $status = $live ? 'On sale' : ($ended ? 'Ended' : 'Starts '.$product->sale_starts_on?->format('j M'));
                    @endphp
                    <li class="flex items-center justify-between gap-4 px-5 py-3.5">
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ $product->name }}</p>
                            <p class="text-sm text-muted">
                                {{ \App\Modules\Sales\Support\PriceRule::percent($product->sale_percent) }} off
                                @if ($product->sale_starts_on) · from {{ $product->sale_starts_on->format('j M Y') }} @endif
                                @if ($product->sale_ends_on) · until {{ $product->sale_ends_on->format('j M Y') }} @else · no end date @endif
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-3">
                            <x-status :tone="$live ? 'success' : 'neutral'">{{ $status }}</x-status>
                            @if ($canUpdate)
                                <form method="POST" action="{{ route('settings.store.sales.destroy', $product) }}" data-confirm-title="End the sale on {{ e($product->name) }}?" data-confirm-message="It goes back to its normal price straight away." data-confirm-ok="End sale" data-danger data-loading-text="Ending…">
                                    @csrf @method('DELETE')
                                    <button class="min-h-11 rounded-lg border border-line px-3 text-sm font-medium hover:bg-canvas">End</button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.store.sales.store') }}" class="grid gap-4 border-t border-line p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the sale">
                @csrf
                <h3 class="text-sm font-semibold">Put a product on sale</h3>
                <x-select name="product_id" label="Product" required :options="$saleProducts" placeholder="Choose a product" hint="Choosing one already on sale changes its sale." />
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-field name="sale_percent" label="Discount (%)" type="number" min="0.01" max="90" step="0.01" inputmode="decimal" required placeholder="e.g. 20" />
                    <x-field name="sale_starts_on" label="From" type="date" hint="Empty: today." />
                    <x-field name="sale_ends_on" label="Until (last day)" type="date" hint="Empty: until you end it." />
                </div>
                <p class="text-xs text-muted">Only mark down from the price the product normally sells at, so the crossed-out price is genuine.</p>
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save sale</button></div>
            </form>
        @endif
    </section>
</div>
@endsection
