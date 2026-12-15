@extends('layouts.app')

@section('title', 'Credit note for '.$invoice->number)

@section('content')
@php use App\Modules\Inventory\Support\StockLedger; @endphp
<form method="POST" action="{{ route('sales.invoices.credit.store', $invoice) }}" class="mx-auto flex max-w-3xl flex-col gap-5 pb-28" x-data="{ restock: {{ old('restock') ? 'true' : 'false' }} }"
      data-confirm-title="Issue this credit note?" data-confirm-message="It reduces what {{ e($invoice->customer_name ?? 'the customer') }} owes on {{ $invoice->number }}." data-confirm-ok="Issue credit note" data-loading-text="Saving…" data-error-title="Check the credit note">
    @csrf
    <header>
        <a href="{{ route('sales.invoices.show', $invoice) }}" class="text-sm text-muted underline">← {{ $invoice->number }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Credit note</h1>
        <p class="text-muted">Choose what is being credited, for example goods the customer sent back.</p>
    </header>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="cl-title">
        <h2 id="cl-title" class="border-b border-line px-4 py-3 font-semibold">Quantity to credit</h2>
        <ul class="divide-y divide-line">
            @foreach ($invoice->lines as $line)
                @php($left = round((float) $line->quantity - (float) ($credited[$line->id] ?? 0), 3))
                <li class="grid gap-2 px-4 py-3 sm:grid-cols-[1fr_8rem] sm:items-center">
                    <div class="min-w-0"><p class="truncate font-semibold">{{ $line->description }}</p><p class="text-[13px] text-muted"><span class="font-mono">{{ $line->sku }}</span> · invoiced {{ StockLedger::qty($line->quantity) }} {{ $line->unit_name }}, {{ StockLedger::qty($left) }} left to credit</p></div>
                    <input type="number" name="quantities[{{ $line->id }}]" value="{{ old("quantities.{$line->id}") }}" min="0" max="{{ $left }}" step="any" inputmode="decimal" placeholder="0" @disabled($left <= 0)
                           aria-label="Quantity of {{ $line->sku }} to credit" class="h-11 w-full rounded-lg border border-line bg-white px-3 text-right focus:border-brand-600 focus:ring-0 disabled:bg-canvas">
                </li>
            @endforeach
        </ul>
    </section>

    <section class="grid gap-3 rounded-xl border border-line bg-white p-4">
        <label class="flex items-center justify-between gap-4">
            <span><span class="block text-sm font-medium">Goods come back to stock</span><span class="block text-[13px] text-muted">Batch-tracked items are not restocked automatically.</span></span>
            <input type="hidden" name="restock" value="0"><input type="checkbox" name="restock" value="1" x-model="restock" class="switch">
        </label>
        <label class="flex flex-col gap-1.5" x-show="restock" x-cloak>
            <span class="text-sm font-medium">Back to</span>
            <select name="location_id" class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id') == $l->id)>{{ $l->name }}</option>@endforeach</select>
        </label>
        <label class="flex flex-col gap-1.5"><span class="text-sm font-medium">Reason</span><input name="reason" value="{{ old('reason') }}" maxlength="500" placeholder="Damaged on arrival" class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0"></label>
    </section>

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
        <div class="mx-auto flex max-w-3xl justify-end"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Issue credit note</button></div>
    </div>
</form>
@endsection
