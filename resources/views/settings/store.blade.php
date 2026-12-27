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

    <section class="rounded-xl border border-line bg-white" aria-labelledby="refunds-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="refunds-title" class="font-semibold">Refunds</h2>
            <p class="text-sm text-muted">Customers ask for a refund on their order page. You decide each one under Sales → Refunds.</p>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.store.refunds') }}" class="grid gap-5 p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the refund rules">
                @csrf @method('PUT')
                <label class="flex min-h-11 items-center justify-between gap-4 text-sm font-medium">
                    Customers can ask for a refund online
                    <input type="checkbox" name="refunds_on" value="1" class="switch" @checked(old('_token') ? old('refunds_on') : $company->refunds_on)>
                </label>
                <div class="grid gap-4 border-t border-line pt-5 sm:grid-cols-[12rem_1fr]">
                    <x-field name="refund_days" label="Days to change their mind" type="number" min="0" max="365" inputmode="numeric" required :value="$company->refund_days" hint="After delivery. 0: not possible." />
                    <x-textarea name="refund_conditions" label="Conditions when they change their mind" :value="$company->refund_conditions" rows="4" maxlength="2000" hint="One per line. Customers see them on the product and confirm them when they ask." />
                </div>
                <label class="flex min-h-11 items-center justify-between gap-4 text-sm font-medium">
                    Ask for a photo of damaged or wrong goods
                    <input type="checkbox" name="refund_photo" value="1" class="switch" @checked(old('_token') ? old('refund_photo') : $company->refund_photo)>
                </label>
                <p class="text-sm text-muted">These rules are for changing one’s mind. Goods that are damaged, wrong or not as described have to be put right under Australian consumer law, so customers can always ask about those, also for products that aren’t refundable.</p>
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save refund rules</button></div>
            </form>
            @can('products.update')
                <form method="POST" action="{{ route('settings.store.refundable') }}" class="grid gap-3 border-t border-line p-5" data-confirm-title="Change these products?" data-confirm-message="It counts for new orders. You can still change each product on its own page." data-confirm-ok="Change" data-loading-text="Saving…">
                    @csrf @method('PUT')
                    <p class="text-sm"><strong>{{ number_format((int) $refundable->yes) }} of {{ number_format((int) $refundable->total) }}</strong> products are refundable. Set one product with the “Refundable” switch on its page, or many at once:</p>
                    <div class="grid items-end gap-3 sm:grid-cols-[1fr_auto_auto]">
                        <x-select name="category_id" label="Products in" placeholder="All categories" :options="$categories" :value="null" />
                        <button name="refundable" value="1" class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas">Make refundable</button>
                        <button name="refundable" value="0" class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas">Make not refundable</button>
                    </div>
                </form>
            @endcan
        @else
            <p class="p-5 text-sm">{{ $company->refunds_on ? 'On. '.($company->refund_days ? "{$company->refund_days} days to change their mind." : 'No change-of-mind returns.') : 'Off.' }}</p>
        @endif
    </section>

    @php
        $rates = \App\Modules\Sales\Support\Referrals::rates($company);
        $levels = range(1, \App\Modules\Sales\Support\Referrals::MAX_LEVELS);
    @endphp
    <section class="rounded-xl border border-line bg-white" aria-labelledby="referrals-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="referrals-title" class="font-semibold">Referrals</h2>
            <p class="text-sm text-muted">Customers share a code. When someone who joined with it buys and pays, the referrer gets points, every time. With more levels, the person who referred the referrer gets points too, and so on.</p>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.store.referrals') }}" class="grid gap-5 p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the referrals"
                  x-data="{ rates: @js(array_map(fn ($l) => (string) old('level_'.$l, $rates[$l - 1] ?? ''), $levels)), worth: @js((int) $company->points_per_dollar), own: @js((float) $company->points_earn),
                            points(i) { return Math.floor((Number(this.rates[i]) || 0) * 100 + 0.0001) }, dollars(n) { return '$' + (n / this.worth).toFixed(2) },
                            get total() { return this.rates.reduce((sum, r, i) => sum + this.points(i), 0) } }">
                @csrf @method('PUT')
                <div>
                    <label class="flex min-h-11 items-center justify-between gap-4 text-sm font-medium">
                        Give points for referrals
                        <input type="checkbox" name="referrals_on" value="1" class="switch" @checked(old('_token') ? old('referrals_on') : $company->referrals_on)>
                    </label>
                    @error('referrals_on')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                </div>
                <fieldset>
                    <legend class="text-sm font-semibold">Points per $1 spent</legend>
                    <p class="mt-1 text-sm text-muted">Leave a level empty to stop there. One level is a plain refer-a-friend.</p>
                    <div class="mt-3 divide-y divide-line border-y border-line">
                        @foreach ($levels as $i => $level)
                            <div class="grid grid-cols-[1fr_6rem] items-center gap-x-4 gap-y-1 py-2.5 sm:grid-cols-[1fr_7rem_12rem]">
                                <label for="level_{{ $level }}" class="text-sm"><span class="font-medium">Level {{ $level }}</span> <span class="block text-xs text-muted">{{ ['Referred the buyer', 'Referred level 1', 'Referred level 2', 'Referred level 3', 'Referred level 4'][$i] }}</span></label>
                                <input id="level_{{ $level }}" name="level_{{ $level }}" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0" x-model="rates[{{ $i }}]" value="{{ old('level_'.$level, $rates[$i] ?? '') }}" class="h-11 rounded-lg border bg-white px-3 text-right text-base tabular-nums @error('level_'.$level) border-red-500 @else border-line @enderror focus:border-brand-600 focus:ring-0">
                                @if ($company->points_per_dollar)<p class="col-span-2 text-sm tabular-nums text-muted sm:col-span-1 sm:text-right" x-show="points({{ $i }})" x-text="`$100 order: ${points({{ $i }})} points (${dollars(points({{ $i }}))})`"></p>@endif
                                @error('level_'.$level)<p class="col-span-full text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                    @if ($company->points_per_dollar)
                        <p class="mt-3 text-sm">On a $100 order the referrers get <strong x-text="dollars(total)"></strong> in points together, on top of <span x-text="dollars(own * 100)"></span> for the buyer.</p>
                    @endif
                </fieldset>
                <ul class="list-disc space-y-1 pl-5 text-sm text-muted">
                    <li>Points arrive when the invoice is paid in full, and go back when goods are returned.</li>
                    <li>Joining is free and signing people up earns nothing by itself. New rates count for new invoices.</li>
                    <li>Australian law limits referral rewards and bans pyramid schemes. Have a lawyer check your levels and wording before you turn this on for real customers.</li>
                </ul>
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save referrals</button></div>
            </form>
        @else
            <p class="p-5 text-sm">{{ $company->referrals_on && $rates ? 'On. Points per $1, from level 1: '.implode(' / ', $rates).'.' : 'Off.' }}</p>
        @endif
    </section>
</div>
@endsection
