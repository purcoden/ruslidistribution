@extends('layouts.app')

@section('title', 'Receive '.$order->number)

@section('content')
@php
    $cell = 'h-10 w-full rounded-lg border border-line bg-white px-2.5 text-[15px] focus:border-brand-600 focus:ring-0';
@endphp
<form method="POST" action="{{ route('purchasing.receipts.store', $order) }}" enctype="multipart/form-data" x-data="goodsReceipt({ lines: @js($lines) })"
      class="mx-auto flex max-w-4xl flex-col gap-5 pb-24" data-loading-text="Posting receipt…" data-error-title="Check the receipt"
      data-confirm-title="Post this receipt?" data-confirm-message="Stock at {{ $order->location->name }} goes up and average costs are updated. This can't be undone." data-confirm-ok="Post receipt">
    @csrf
    <header>
        <a href="{{ route('purchasing.orders.show', $order) }}" class="text-sm text-muted underline">← {{ $order->number }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Receive goods</h1>
        <p class="text-muted">{{ $order->supplier->name }} · into {{ $order->location->name }} · {{ $order->company->name }}</p>
    </header>

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
        <x-field name="delivery_note" label="Delivery note no." maxlength="60" autocomplete="off" />
        <x-field name="supplier_invoice" label="Supplier invoice no." maxlength="60" autocomplete="off" />
        @if ($order->isForeign())
            <div class="flex flex-col gap-1.5 sm:col-span-2">
                <label for="exchange_rate" class="text-sm font-medium">Actual rate</label>
                <div class="flex items-center gap-2">
                    <span class="text-sm text-muted">1 AUD =</span>
                    <input id="exchange_rate" name="exchange_rate" type="number" step="0.000001" min="0.000001" inputmode="decimal" value="{{ old('exchange_rate', (float) $order->exchange_rate) }}"
                           class="h-11 w-36 rounded-lg border border-line px-3 tabular-nums focus:border-brand-600 focus:ring-0">
                    <span class="text-sm font-semibold">{{ $order->currency }}</span>
                </div>
                <p class="text-xs text-muted">From the supplier's invoice or the bank. Costs are worked out in AUD at this rate.</p>
                @error('exchange_rate')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
            </div>
        @endif
        <div class="flex flex-col gap-1.5 sm:col-span-2">
            <label for="photo" class="text-sm font-medium">Photo of the delivery note (optional)</label>
            <input id="photo" name="photo" type="file" accept="image/*" capture="environment" class="text-sm file:mr-3 file:min-h-10 file:rounded-lg file:border file:border-line file:bg-white file:px-4 file:font-semibold">
            @error('photo')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>
    </section>

    <section class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:p-5" aria-labelledby="lines-title" @scanned="scan($event.detail)">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="lines-title" class="font-semibold">Items still to come</h2>
            <div class="flex gap-3 text-sm font-semibold text-brand-700">
                <button type="button" @click="fillAll()" class="underline">Receive all</button>
                <button type="button" @click="clearAll()" class="text-muted underline">Clear</button>
            </div>
        </div>
        <div class="flex gap-2">
            <label for="scan-input" class="sr-only">Scan a barcode</label>
            <input id="scan-input" type="search" x-model="query" @keydown.enter.prevent="scan(query)" autocomplete="off" placeholder="Scan a barcode to count it in"
                   class="h-11 flex-1 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
            <x-scan-button />
        </div>
        @error('received')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror

        <ul class="grid gap-2">
            <template x-for="line in lines" :key="line.id">
                <li :id="`line-${line.id}`" class="grid gap-2 rounded-lg border p-3" :class="Number(line.quantity) > 0 ? 'border-brand-300 bg-brand-50/30' : 'border-line'">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold" x-text="line.name"></p>
                            <p class="font-mono text-xs text-muted" x-text="`${line.sku} · ${line.remaining} ${line.unit} to come${line.factor > 1 ? ` (× ${line.factor})` : ''}`"></p>
                        </div>
                        <label class="flex w-28 shrink-0 flex-col gap-1">
                            <span class="text-xs text-muted" x-text="`Received (${line.unit})`"></span>
                            <input type="number" :name="`received[${line.id}][quantity]`" x-model="line.quantity" min="0" :max="line.remaining" step="0.001" inputmode="decimal" class="{{ $cell }} text-right font-semibold tabular-nums">
                        </label>
                    </div>
                    <template x-if="line.tracked && Number(line.quantity) > 0">
                        <div class="flex flex-wrap gap-2">
                            <label class="flex min-w-40 flex-1 flex-col gap-1" x-show="line.batches.length">
                                <span class="text-xs text-muted">Batch</span>
                                <select :name="`received[${line.id}][batch_id]`" x-model="line.batch_id" class="{{ $cell }}">
                                    <option value="">New batch…</option>
                                    <template x-for="b in line.batches" :key="b.id"><option :value="b.id" x-text="b.label"></option></template>
                                </select>
                            </label>
                            <label class="flex w-40 flex-col gap-1" x-show="!line.batch_id">
                                <span class="text-xs text-muted">Expiry date</span>
                                <input type="date" :name="`received[${line.id}][expiry_date]`" x-model="line.expiry_date" :required="!line.batch_id" class="{{ $cell }}">
                            </label>
                            <label class="flex w-36 flex-col gap-1" x-show="!line.batch_id">
                                <span class="text-xs text-muted">Batch no. (optional)</span>
                                <input type="text" :name="`received[${line.id}][batch_number]`" x-model="line.batch_number" maxlength="40" class="{{ $cell }}">
                            </label>
                        </div>
                    </template>
                </li>
            </template>
        </ul>
    </section>

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
        <x-textarea name="damage_note" label="Damaged or missing" rows="2" maxlength="2000" placeholder="E.g. 2 cartons crushed, refused" />
        <x-textarea name="note" label="Other notes" rows="2" maxlength="2000" />
    </section>

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
        <div class="mx-auto flex max-w-4xl items-center justify-end gap-3">
            <p class="mr-auto text-sm text-muted" x-text="count ? `${count} of ${lines.length} items` : 'Nothing entered yet'"></p>
            <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700 disabled:opacity-50" :disabled="!count">Post receipt</button>
        </div>
    </div>
</form>
@endsection
