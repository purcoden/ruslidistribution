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
                    <x-select name="order_making" label="Order step before “Ready”" required :options="\App\Modules\Sales\Support\OrderProgress::MAKING" :value="$company->order_making ?? 'packing'" hint="Customers see it, with its animation, while they follow their order." />
                </div>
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
            <p class="text-sm text-muted">Customers get points when they register and for what they buy, and use them for a discount on goods in the web store. Points can't be exchanged for cash; the store says so.</p>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.store.points') }}" class="grid gap-4 p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the points">
                @csrf @method('PUT')
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="points_per_dollar" label="Points for $1 off" type="number" min="1" step="1" inputmode="numeric" :value="$company->points_per_dollar" placeholder="Off" hint="Empty: this store has no points." />
                    <x-field name="points_signup" label="Points for registering" type="number" min="0" step="1" inputmode="numeric" required :value="$company->points_signup" :hint="$company->points_per_dollar && $company->points_signup ? 'Worth '.Money::format(\App\Modules\Sales\Support\Points::worth($company, $company->points_signup)).'.' : 'New accounts only.'" />
                    <x-field name="points_earn" label="Points per $1 spent" type="number" min="0" step="0.01" inputmode="decimal" required :value="(float) $company->points_earn"
                             :hint="(float) $company->points_earn && $company->points_per_dollar ? 'Gives back '.round($company->points_earn / $company->points_per_dollar * 100, 1).'% of what they spend. Added once the order is paid.' : '0: purchases earn nothing. Points are added once the order is paid.'" />
                    <x-field name="points_min_redeem" label="Fewest points to use at once" type="number" min="0" step="1" inputmode="numeric" required :value="$company->points_min_redeem" />
                    <x-field name="points_max_percent" label="Most points can take off (%)" type="number" min="1" max="100" step="1" inputmode="numeric" required :value="$company->points_max_percent" hint="Of the goods in an order. Delivery is always paid." />
                </div>
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save points</button></div>
            </form>
        @else
            <p class="p-5 text-sm">{{ $company->points_per_dollar ? "{$company->points_per_dollar} points take $1 off. New accounts get {$company->points_signup}, and every $1 spent earns ".(float) $company->points_earn.'.' : 'This store has no points.' }}</p>
        @endif
    </section>
</div>
@endsection
