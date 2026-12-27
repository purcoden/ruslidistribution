@extends('layouts.app')

@php
    $editing = $order !== null;
    $small = 'h-10 w-full rounded-lg border border-line bg-white px-2.5 text-[15px] focus:border-brand-600 focus:ring-0';
    $fieldClass = 'h-11 w-full rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0';
    $o = $preset['order'] ?? [];
@endphp
@section('title', $editing ? 'Change '.$order->number : 'New sales order')

@section('content')
<form method="POST" action="{{ $editing ? route('sales.orders.update', $order) : route('sales.orders.store') }}" class="mx-auto flex max-w-4xl flex-col gap-5 pb-40"
      x-data="orderForm(@js(['urls' => ['customers' => route('sales.customers'), 'items' => route('sales.items'), 'preview' => route('sales.orders.preview')], 'orderId' => $order?->id, 'customer' => $preset, 'lines' => $lines, 'destinations' => $order?->destinations->map->only(['id', 'recipient', 'phone', 'email', 'address_line', 'suburb', 'state', 'postcode', 'instructions'])->all() ?? []]))"
      @scanned="scanned($event.detail)" @submit="submit($event)" data-no-confirm data-loading-text="Saving…" data-error-title="Check the order">
    @csrf
    @if ($editing) @method('PUT') @endif

    <header>
        <a href="{{ $editing ? route('sales.orders.show', $order) : route('sales.orders.index') }}" class="text-sm text-muted underline">← {{ $editing ? $order->number : 'Sales orders' }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Change '.$order->number : 'New sales order' }}</h1>
        <p class="text-muted">For {{ $activeCompany->name }}. Prices, GST and credit are worked out for you.</p>
    </header>

    <section class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:p-5" aria-labelledby="customer-title">
        <h2 id="customer-title" class="font-semibold">Customer</h2>
        <input type="hidden" name="customer_id" :value="customer?.id ?? ''">

        <div x-show="!customer" class="relative">
            <label for="customer-search" class="sr-only">Find a customer</label>
            <input id="customer-search" type="search" x-model="customerQuery" @input="searchCustomers()" autocomplete="off" placeholder="Name, code, email or ABN" class="{{ $fieldClass }}">
            <ul x-show="customers.length" x-cloak class="absolute inset-x-0 top-12 z-20 max-h-72 overflow-y-auto rounded-lg border border-line bg-white shadow-lg" role="listbox">
                <template x-for="c in customers" :key="c.id">
                    <li><button type="button" @click="pickCustomer(c)" class="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left hover:bg-canvas">
                        <span class="min-w-0"><span class="block truncate text-sm font-medium" x-text="c.name"></span><span class="font-mono text-xs text-muted" x-text="c.code"></span></span>
                        <span x-show="c.status !== 'active'" class="shrink-0 text-xs font-semibold text-amber-700" x-text="c.status === 'blocked' ? 'Blocked' : 'On hold'"></span>
                    </button></li>
                </template>
            </ul>
        </div>

        <div x-show="customer" x-cloak class="flex items-start justify-between gap-3 rounded-lg bg-canvas px-3 py-2.5">
            <div class="min-w-0 text-sm">
                <p class="truncate font-semibold" x-text="customer?.name"></p>
                <p class="text-muted"><span class="font-mono" x-text="customer?.code"></span><span x-show="customer?.level"> · <span x-text="customer?.level"></span></span><span x-show="customer?.status !== 'active'" class="font-semibold text-amber-700"> · <span x-text="customer?.status === 'blocked' ? 'Blocked' : 'On hold'"></span></span></p>
                <p class="mt-0.5 text-muted" x-text="creditText"></p>
            </div>
            @unless ($editing)<button type="button" @click="clearCustomer()" class="shrink-0 text-sm font-semibold text-brand-700">Change</button>@endunless
        </div>

        <div x-show="customer" x-cloak class="grid gap-3 sm:grid-cols-2">
            <label class="flex flex-col gap-1.5 sm:col-span-2" x-show="!destinations.length">
                <span class="text-sm font-medium">Deliver to</span>
                <select name="address_id" x-model="addressId" class="{{ $fieldClass }}">
                    <option value="">No address (collect or add later)</option>
                    <template x-for="a in customer?.addresses ?? []" :key="a.id"><option :value="String(a.id)" x-text="a.label"></option></template>
                </select>
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium">Delivery date</span>
                <input type="date" name="delivery_date" value="{{ old('delivery_date', $o['delivery_date'] ?? '') }}" min="{{ today()->toDateString() }}" class="{{ $fieldClass }}">
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium">Customer’s PO number</span>
                <input name="customer_reference" value="{{ old('customer_reference', $o['customer_reference'] ?? '') }}" maxlength="60" class="{{ $fieldClass }}">
            </label>
            <label class="flex flex-col gap-1.5 sm:col-span-2">
                <span class="text-sm font-medium">Delivery instructions</span>
                <input name="delivery_instructions" value="{{ old('delivery_instructions', $o['delivery_instructions'] ?? '') }}" maxlength="300" placeholder="Back door, call on arrival" class="{{ $fieldClass }}">
            </label>
        </div>
    </section>

    @if ($order?->destinations->isNotEmpty())
        <section class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:p-5" aria-labelledby="to-title">
            <div class="flex items-baseline justify-between gap-3">
                <h2 id="to-title" class="font-semibold">Deliver to</h2>
                <button type="button" @click="addDestination()" x-show="destinations.length < 20" class="text-sm font-semibold text-brand-700">Add address</button>
            </div>
            <template x-for="(to, index) in destinations" :key="to.key">
                <fieldset class="grid gap-2 rounded-lg border border-line p-3 sm:grid-cols-6">
                    <legend class="sr-only" x-text="`Address ${index + 1}`"></legend>
                    <div class="flex items-center justify-between gap-3 sm:col-span-6">
                        <p class="text-sm font-semibold"><span x-text="`Address ${index + 1}`"></span> <span class="font-normal text-muted" x-text="goesTo(to)"></span></p>
                        <button type="button" x-show="destinations.length > 1" @click="removeDestination(to)" class="text-sm font-semibold text-red-700">Remove</button>
                    </div>
                    @foreach ([
                        ['recipient', 'Recipient', 'sm:col-span-2', 'required maxlength=120'], ['phone', 'Phone', 'sm:col-span-2', 'type=tel maxlength=30'], ['email', 'Email', 'sm:col-span-2', 'type=email maxlength=190'],
                        ['address_line', 'Street address', 'sm:col-span-6', 'required maxlength=190'], ['suburb', 'Suburb', 'sm:col-span-3', 'required maxlength=100'], ['state', 'State', 'sm:col-span-1', ''],
                        ['postcode', 'Postcode', 'sm:col-span-2', 'required maxlength=4 inputmode=numeric'], ['instructions', 'Delivery instructions', 'sm:col-span-6', 'maxlength=255'],
                    ] as [$name, $label, $span, $attributes])
                        <label class="flex flex-col gap-1 {{ $span }}"><span class="text-xs text-muted">{{ $label }}</span>
                            @if ($name === 'state')
                                <select :name="`destinations[${index}][state]`" x-model="to.state" class="{{ $small }}">@foreach (\App\Support\Enums\AustralianState::cases() as $state)<option>{{ $state->value }}</option>@endforeach</select>
                            @else
                                <input :name="`destinations[${index}][{{ $name }}]`" x-model="to.{{ $name }}" autocomplete="off" {!! $attributes !!} class="{{ $small }}">
                            @endif
                        </label>
                    @endforeach
                </fieldset>
            </template>
        </section>
    @endif

    <section x-show="customer" x-cloak class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:p-5" aria-labelledby="items-title">
        <div class="flex items-baseline justify-between gap-3">
            <h2 id="items-title" class="font-semibold">Items</h2>
            <span class="text-xs text-muted" x-text="`${lines.length} ${lines.length === 1 ? 'item' : 'items'}`"></span>
        </div>
        <div class="relative">
            <div class="flex gap-2">
                <div class="relative flex-1">
                    <label for="item-search" class="sr-only">Find an item</label>
                    <input id="item-search" x-ref="query" type="search" x-model="query" @input="search()" @keydown.enter.prevent="searchNow()" autocomplete="off"
                           placeholder="Scan or type a name, SKU or barcode" class="{{ $fieldClass }}">
                    <span x-show="searching" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-muted">Searching…</span>
                </div>
                <x-scan-button />
            </div>
            <ul x-show="results.length" x-cloak class="absolute inset-x-0 top-12 z-20 max-h-80 overflow-y-auto rounded-lg border border-line bg-white shadow-lg" role="listbox">
                <template x-for="item in results" :key="item.variant_id">
                    <li><button type="button" @click="add(item)" class="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left hover:bg-canvas">
                        <span class="min-w-0"><span class="block truncate text-sm font-medium" x-text="item.name"></span><span class="font-mono text-xs text-muted" x-text="item.sku"></span></span>
                        <span class="shrink-0 text-right text-xs"><span class="block tabular-nums" x-text="money(item.price)"></span><span class="text-muted" x-text="`${qty(Math.max(item.available, 0))} available`"></span></span>
                    </button></li>
                </template>
            </ul>
        </div>

        <p x-show="!lines.length" class="rounded-lg border border-dashed border-line px-4 py-8 text-center text-sm text-muted">No items yet. Scan a barcode or search above.</p>

        <ul class="grid gap-2">
            <template x-for="(line, index) in lines" :key="line.key">
                <li class="grid gap-2 rounded-lg border border-line p-3">
                    <input type="hidden" :name="`lines[${index}][variant_id]`" :value="line.variant_id">
                    <template x-if="edited(line)"><input type="hidden" :name="`lines[${index}][price]`" :value="line.price"></template>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold" x-text="line.name"></p>
                            <p class="text-xs text-muted"><span class="font-mono" x-text="line.sku"></span><span x-show="short(line)" class="font-semibold text-amber-700"> · Short by <span x-text="qty(-line.available)"></span> (backorder)</span></p>
                        </div>
                        <button type="button" @click="remove(line)" class="-mr-1 -mt-1 flex size-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700" :aria-label="`Remove ${line.sku}`">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <label class="flex flex-col gap-1"><span class="text-xs text-muted">Quantity</span>
                            <input type="number" :name="`lines[${index}][quantity]`" x-model="line.quantity" @input="refreshSoon()" min="0" step="any" inputmode="decimal" required class="{{ $small }}"></label>
                        <label class="flex flex-col gap-1"><span class="text-xs text-muted">Unit</span>
                            <select :name="`lines[${index}][unit_id]`" x-model="line.unit_id" @change="refreshSoon()" class="{{ $small }}">
                                <option value="" x-text="line.units.find((u) => u.factor === 1)?.name ?? 'Each'"></option>
                                <template x-for="u in line.units.filter((u) => u.factor > 1)" :key="u.id"><option :value="String(u.id)" x-text="`${u.name} (× ${u.factor})`"></option></template>
                            </select></label>
                        <label class="flex flex-col gap-1"><span class="text-xs text-muted">Price ($)</span>
                            <input type="number" :value="edited(line) ? line.price : Number(line.shown).toFixed(2)" @input="line.price = $event.target.value; refreshSoon()" min="0" step="0.01" inputmode="decimal" :class="edited(line) && 'border-amber-400'" class="{{ $small }}"></label>
                    </div>
                    <template x-if="destinations.length">
                        <div>
                            <input type="hidden" :name="`lines[${index}][destination]`" :value="destinationIndex(line)">
                            <label x-show="destinations.length > 1" class="flex flex-col gap-1"><span class="text-xs text-muted">Goes to</span>
                                <select x-model="line.destination" @change="refreshSoon()" class="{{ $small }}">
                                    <template x-for="(to, i) in destinations" :key="to.key"><option :value="to.key" :selected="to.key === line.destination" x-text="`${i + 1}. ${to.recipient || 'New address'}${to.suburb ? ', ' + to.suburb : ''}`"></option></template>
                                </select></label>
                        </div>
                    </template>
                    <div class="flex items-center justify-between gap-3 text-xs text-muted">
                        <span class="min-w-0 truncate"><span x-text="line.note"></span><button type="button" x-show="edited(line)" @click="resetPrice(line)" class="ml-2 font-semibold text-brand-700">Use quoted price</button></span>
                        <span class="shrink-0 text-sm font-semibold tabular-nums text-ink" x-text="line.line_total !== undefined ? money(line.line_total) : ''"></span>
                    </div>
                </li>
            </template>
        </ul>

        <label class="flex flex-col gap-1.5">
            <span class="text-sm font-medium">Notes <span class="font-normal text-muted">(internal, not on the confirmation)</span></span>
            <textarea name="notes" rows="2" maxlength="2000" class="rounded-lg border border-line bg-white px-3 py-2 focus:border-brand-600 focus:ring-0">{{ old('notes', $o['notes'] ?? '') }}</textarea>
        </label>
    </section>

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]" x-show="customer" x-cloak>
        <div class="mx-auto grid max-w-4xl gap-2">
            <template x-if="preview.refuse"><p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert" x-text="preview.refuse"></p></template>
            <template x-if="!preview.refuse && preview.approval.length"><p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">Needs approval: <span x-text="preview.approval.join('; ')"></span>.</p></template>
            <template x-if="!preview.refuse && preview.warnings.length"><p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status" x-text="preview.warnings.join('; ') + '.'"></p></template>
            <div class="flex items-center justify-between gap-3">
                <p class="text-sm text-muted">
                    <span class="text-lg font-bold tabular-nums text-ink" x-text="money(preview.total)"></span>
                    @if ($activeCompany->gst_registered)<span> incl. <span x-text="money(preview.gst)"></span> GST</span>@endif
                    <span x-show="busy" class="ml-1">· updating…</span>
                </p>
                <button :disabled="!lines.length || preview.refuse || busy" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700 disabled:opacity-50">{{ $editing ? 'Save changes' : 'Save order' }}</button>
            </div>
        </div>
    </div>
</form>
@endsection
