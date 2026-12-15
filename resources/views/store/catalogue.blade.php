@extends('store.layout')
@section('title', 'Order')
@section('content')
@php use App\Support\Money; @endphp
<div x-data="store({ urls: @js($urls), addressId: @js($customer->addresses->firstWhere('is_default', true)?->id ?? $customer->addresses->first()?->id) })" class="grid gap-5 lg:grid-cols-[1fr_340px]">
    <section class="flex flex-col gap-3">
        @if ($held)<p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Your account is new, so your first orders are checked by our team before we pack them.</p>@endif
        @if ($credit['limit'] !== null)<p class="text-sm text-muted">Credit available: <strong class="text-ink">{{ Money::format(max(0, $credit['remaining'])) }}</strong> of {{ Money::format($credit['limit']) }}@if ($credit['overdue'] > 0) · <span class="text-red-700">{{ Money::format($credit['overdue']) }} overdue</span>@endif</p>@endif
        <input type="search" x-model="query" @input="search()" placeholder="Search by name, SKU or barcode" class="min-h-12 w-full rounded-lg border border-line bg-white px-3 text-base focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30" aria-label="Search products">
        <p x-show="!loading && !items.length" x-cloak class="py-8 text-center text-muted">Nothing matches that search.</p>
        <ul class="flex flex-col gap-2">
            <template x-for="item in items" :key="item.variant_id">
                <li class="rounded-lg border border-line bg-white p-3">
                    <p class="text-sm font-semibold" x-text="item.name"></p><p class="text-xs text-muted" x-text="item.sku"></p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <template x-for="u in item.units" :key="u.id">
                            <div class="flex items-center gap-2 rounded-lg border border-line px-2 py-1">
                                <span class="text-sm"><span x-text="u.name"></span> <span class="text-muted" x-text="u.factor > 1 ? '×' + u.factor : ''"></span><br><strong x-text="money(u.price)"></strong></span>
                                <input type="number" min="0" step="1" inputmode="numeric" :value="qtyOf(item, u) || ''" placeholder="0" @change="set(item, u, $event.target.value)" class="h-11 w-16 rounded-lg border border-line text-center" :aria-label="'Quantity of ' + u.name">
                            </div>
                        </template>
                    </div>
                </li>
            </template>
        </ul>
    </section>

    <aside class="flex flex-col gap-3 self-start rounded-xl border border-line bg-white p-4 lg:sticky lg:top-4">
        <h2 class="font-bold">Your order</h2>
        <p x-show="!lines.length" class="text-sm text-muted">Enter quantities to build your order.</p>
        <ul class="divide-y divide-line text-sm"><template x-for="l in lines" :key="l.key">
            <li class="flex justify-between gap-3 py-2"><span><span x-text="l.quantity + ' × ' + l.unit"></span> <span x-text="l.name"></span></span><span class="whitespace-nowrap font-medium" x-text="l.total === null ? '…' : money(l.total)"></span></li>
        </template></ul>
        <template x-if="lines.length">
            <div class="flex flex-col gap-3">
                <dl class="grid grid-cols-2 gap-y-1 text-sm"><dt class="text-muted">Subtotal</dt><dd class="text-right" x-text="money(totals.subtotal)"></dd><dt class="text-muted">GST</dt><dd class="text-right" x-text="money(totals.gst)"></dd><dt class="font-bold">Total</dt><dd class="text-right text-lg font-bold" x-text="money(totals.total)"></dd></dl>
                <p x-show="totals.refuse" class="rounded-lg bg-red-50 p-2 text-sm text-red-800" x-text="totals.refuse"></p>
                <p x-show="totals.held && !totals.refuse" class="rounded-lg bg-amber-50 p-2 text-sm text-amber-900">This order will be checked by our team before it is confirmed.</p>
                <label class="flex flex-col gap-1 text-sm font-medium">Deliver to
                    <select x-model="addressId" class="min-h-11 rounded-lg border border-line bg-white px-2 font-normal">
                        @foreach ($customer->addresses as $a)<option value="{{ $a->id }}">{{ $a->oneLine() }}</option>@endforeach
                    </select></label>
                <label class="flex flex-col gap-1 text-sm font-medium">Delivery date (optional)<input type="date" x-model="deliveryDate" min="{{ $minDate }}" class="min-h-11 rounded-lg border border-line px-2 font-normal"></label>
                <label class="flex flex-col gap-1 text-sm font-medium">Your PO number (optional)<input type="text" x-model="reference" maxlength="60" class="min-h-11 rounded-lg border border-line px-2 font-normal"></label>
                <label class="flex flex-col gap-1 text-sm font-medium">Notes (optional)<textarea x-model="notes" maxlength="500" rows="2" class="rounded-lg border border-line px-2 py-2 font-normal"></textarea></label>
                <button type="button" @click="place()" :disabled="busy || totals.refuse" class="min-h-12 rounded-lg bg-brand-600 font-semibold text-white hover:bg-brand-700 disabled:opacity-50" x-text="busy ? 'Placing…' : 'Place order'"></button>
            </div>
        </template>
    </aside>
</div>
@endsection
