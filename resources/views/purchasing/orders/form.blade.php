@extends('layouts.app')

@section('title', $order ? 'Edit '.$order->number : 'New purchase order')

@section('content')
@php
    $editing = $order !== null;
    $cell = 'h-10 w-full rounded-lg border border-line bg-white px-2.5 text-[15px] tabular-nums focus:border-brand-600 focus:ring-0';
    $config = [
        'itemsUrl' => route('purchasing.orders.items'),
        'suppliers' => $suppliers->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'currency' => $s->currency])->values(),
        'taxCodes' => $taxCodes->map(fn ($t) => ['id' => $t->id, 'code' => $t->code, 'rate' => (float) $t->rate])->values(),
        'lastRates' => $lastRates,
        'limit' => $approvalLimit,
        'supplierId' => old('supplier_id', $preset),
        'rate' => old('exchange_rate', $editing && $order->currency !== 'AUD' ? (float) $order->exchange_rate : ''),
        'lines' => $lines,
    ];
@endphp
<form method="POST" action="{{ $editing ? route('purchasing.orders.update', $order) : route('purchasing.orders.store') }}" x-data="purchaseOrder(@js($config))"
      class="mx-auto flex max-w-5xl flex-col gap-5 pb-28" data-no-confirm data-loading-text="Saving order…" data-error-title="Check the order">
    @csrf
    @if ($editing) @method('PUT') @endif
    <header>
        <a href="{{ $editing ? route('purchasing.orders.show', $order) : route('purchasing.orders.index') }}" class="text-sm text-muted underline">← {{ $editing ? $order->number : 'Purchase orders' }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Edit '.$order->number : 'New purchase order' }}</h1>
        <p class="text-muted">
            For {{ $activeCompany->name }}. Prices exclude GST.
            @if ($editing && $order->status !== 'draft')<strong class="text-amber-800">Saving puts the order back to draft; it needs to be submitted again.</strong>@endif
        </p>
    </header>

    @if ($suppliers->isEmpty())
        <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Add a supplier first. <a href="{{ route('suppliers.create') }}" class="font-semibold underline">Add supplier</a></p>
    @endif

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2 lg:grid-cols-4">
        <div class="flex flex-col gap-1.5 sm:col-span-2">
            <label for="supplier_id" class="text-sm font-medium">Supplier <span class="text-red-600" aria-hidden="true">*</span></label>
            <select id="supplier_id" name="supplier_id" x-model="supplierId" required class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                <option value="">Choose…</option>
                <template x-for="s in suppliers" :key="s.id"><option :value="String(s.id)" x-text="s.currency === 'AUD' ? s.name : `${s.name} (${s.currency})`" :selected="String(s.id) === supplierId"></option></template>
            </select>
            @error('supplier_id')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>
        <x-select name="location_id" label="Deliver to" required :options="$locations" :value="$order?->location_id ?? array_key_first($locations)" class="sm:col-span-2" />
        <x-field name="order_date" label="Order date" type="date" required :value="$order?->order_date?->toDateString() ?? now()->toDateString()" />
        <x-field name="expected_date" label="Expected" type="date" :value="$order?->expected_date?->toDateString()" />
        <div class="flex flex-col gap-1.5 sm:col-span-2" x-show="currency !== 'AUD'" x-cloak>
            <label for="exchange_rate" class="text-sm font-medium">Estimated rate <span class="text-red-600" aria-hidden="true">*</span></label>
            <div class="flex items-center gap-2">
                <span class="shrink-0 text-sm text-muted">1 AUD =</span>
                <input id="exchange_rate" name="exchange_rate" type="number" x-model="rate" step="0.000001" min="0.000001" inputmode="decimal" :required="currency !== 'AUD'" :disabled="currency === 'AUD'"
                       class="h-11 w-36 rounded-lg border border-line px-3 tabular-nums focus:border-brand-600 focus:ring-0">
                <span class="text-sm font-semibold" x-text="currency"></span>
            </div>
            <p class="text-xs text-muted">The actual rate is entered when the goods arrive.</p>
            @error('exchange_rate')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>
        <x-textarea name="note" label="Note to supplier" :value="$order?->note" rows="2" maxlength="2000" class="sm:col-span-2 lg:col-span-4" hint="Printed on the order." />
    </section>

    <section class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:p-5" aria-labelledby="lines-title" @scanned="onScan($event.detail)">
        <div class="flex items-baseline justify-between gap-3">
            <h2 id="lines-title" class="font-semibold">Items</h2>
            <span class="text-xs text-muted" x-text="`Prices in ${currency}, ex GST`"></span>
        </div>
        <div class="relative">
            <div class="flex gap-2">
                <div class="relative flex-1">
                    <label for="item-search" class="sr-only">Find an item</label>
                    <input id="item-search" x-ref="search" type="search" x-model="query" @input="search()" @keydown.enter.prevent="searchNow()" autocomplete="off"
                           placeholder="Scan or type a name, SKU or barcode" class="h-11 w-full rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                    <span x-show="searching" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-muted">Searching…</span>
                </div>
                <x-scan-button />
            </div>
            <ul x-show="results.length" x-cloak class="absolute inset-x-0 top-12 z-20 max-h-80 overflow-y-auto rounded-lg border border-line bg-white shadow-lg" role="listbox">
                <template x-for="item in results" :key="item.id">
                    <li>
                        <button type="button" @click="add(item)" class="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left hover:bg-canvas">
                            <span class="min-w-0"><span class="block truncate text-sm font-medium" x-text="item.name"></span><span class="block font-mono text-xs text-muted" x-text="item.sku"></span></span>
                            <span x-show="item.last_price !== null" class="shrink-0 text-xs text-muted" x-text="`Last ${money(item.last_price, item.last_currency)}`"></span>
                        </button>
                    </li>
                </template>
            </ul>
        </div>

        <p x-show="!lines.length" class="rounded-lg border border-dashed border-line px-4 py-8 text-center text-sm text-muted">No items yet. Scan a barcode or search above.</p>

        <div x-show="lines.length" class="hidden grid-cols-[1fr_7rem_6.5rem_7.5rem_5rem_6rem_7rem_2.25rem] gap-2 px-1 text-xs font-semibold uppercase tracking-wide text-muted lg:grid">
            <span>Item</span><span>Unit</span><span>Qty</span><span>Price</span><span>Disc. %</span><span>Tax</span><span class="text-right">Amount</span><span></span>
        </div>
        <ul class="grid gap-2">
            <template x-for="(line, index) in lines" :key="line.key">
                <li class="grid grid-cols-2 gap-2 rounded-lg border border-line p-3 sm:grid-cols-4 lg:grid-cols-[1fr_7rem_6.5rem_7.5rem_5rem_6rem_7rem_2.25rem] lg:items-center lg:border-0 lg:border-t lg:p-1 lg:pt-2 lg:rounded-none">
                    <input type="hidden" :name="`lines[${index}][variant_id]`" :value="line.variant_id">
                    <div class="col-span-2 flex min-w-0 items-start justify-between gap-2 sm:col-span-4 lg:col-span-1">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold" x-text="line.name"></p>
                            <p class="flex items-center gap-1.5 font-mono text-xs text-muted"><span x-text="line.sku"></span>
                                <input type="text" :name="`lines[${index}][supplier_sku]`" x-model="line.supplier_sku" maxlength="64" placeholder="Their code" :aria-label="`Supplier code for ${line.sku}`"
                                       class="h-7 w-32 rounded border border-transparent bg-transparent px-1.5 hover:border-line focus:border-brand-600 focus:bg-white focus:ring-0">
                            </p>
                        </div>
                        <button type="button" @click="remove(index)" class="-mr-1 -mt-1 flex size-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700 lg:hidden" :aria-label="`Remove ${line.sku}`">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </div>
                    <label class="flex flex-col gap-1"><span class="text-xs text-muted lg:sr-only">Unit</span>
                        <select :name="`lines[${index}][unit_id]`" x-model.number="line.unit_id" @change="changeUnit(line)" class="{{ $cell }}">
                            <template x-for="u in line.units" :key="u.id"><option :value="u.id" x-text="u.factor > 1 ? `${u.name} (${u.factor})` : u.name" :selected="u.id === line.unit_id"></option></template>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1"><span class="text-xs text-muted lg:sr-only">Qty</span>
                        <input type="number" :name="`lines[${index}][quantity]`" x-model="line.quantity" min="0.001" step="0.001" inputmode="decimal" required class="{{ $cell }}">
                    </label>
                    <label class="flex flex-col gap-1"><span class="text-xs text-muted lg:sr-only">Price</span>
                        <input type="number" :name="`lines[${index}][price]`" x-model="line.price" min="0" step="0.0001" inputmode="decimal" required class="{{ $cell }}">
                    </label>
                    <label class="flex flex-col gap-1"><span class="text-xs text-muted lg:sr-only">Disc. %</span>
                        <input type="number" :name="`lines[${index}][discount_percent]`" x-model="line.discount_percent" min="0" max="100" step="0.01" inputmode="decimal" class="{{ $cell }}">
                    </label>
                    <label class="flex flex-col gap-1"><span class="text-xs text-muted lg:sr-only">Tax</span>
                        <select :name="`lines[${index}][tax_code_id]`" x-model.number="line.tax_code_id" class="{{ $cell }}">
                            <template x-for="t in taxCodes" :key="t.id"><option :value="t.id" x-text="t.code" :selected="t.id === line.tax_code_id"></option></template>
                        </select>
                    </label>
                    <p class="col-span-2 self-center text-right text-sm font-semibold tabular-nums sm:col-span-1 lg:col-span-1" x-text="money(lineTotal(line))"></p>
                    <button type="button" @click="remove(index)" class="hidden size-9 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700 lg:flex" :aria-label="`Remove ${line.sku}`">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </li>
            </template>
        </ul>

        <dl x-show="lines.length" class="ml-auto grid w-full max-w-xs gap-1 border-t border-line pt-3 text-sm">
            <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd class="tabular-nums" x-text="money(subtotal)"></dd></div>
            <div class="flex justify-between"><dt class="text-muted">GST</dt><dd class="tabular-nums" x-text="money(taxTotal)"></dd></div>
            <div class="flex justify-between text-base font-bold"><dt>Total</dt><dd class="tabular-nums" x-text="money(total)"></dd></div>
            <div x-show="currency !== 'AUD'" class="flex justify-between text-muted"><dt>≈ in AUD</dt><dd class="tabular-nums" x-text="totalAud === null ? 'Enter the rate' : money(totalAud, 'AUD')"></dd></div>
        </dl>
    </section>

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-end gap-2">
            <p class="mr-auto text-xs text-muted" x-show="lines.length">
                <span class="font-semibold text-ink" x-text="money(total)"></span>
                <span x-show="needsApproval" class="text-amber-800">· above {{ \App\Support\Money::format($approvalLimit) }}, needs approval</span>
            </p>
            <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Save draft</button>
            <button name="submit" value="1" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save & submit</button>
        </div>
    </div>
</form>
@endsection
