@extends('layouts.app')

@section('title', 'Return to supplier')

@section('content')
<form method="POST" action="{{ route('purchasing.returns.store') }}" x-data="stockLines({ lookupUrl: @js(route('stock.lookup')), mode: 'out', lines: [] })"
      class="mx-auto flex max-w-3xl flex-col gap-5 pb-24" data-loading-text="Posting return…" data-error-title="Check the return"
      data-confirm-title="Post this return?" data-confirm-message="The stock leaves the location now." data-confirm-ok="Post return">
    @csrf
    <header>
        <a href="{{ $order ? route('purchasing.orders.show', $order) : route('purchasing.returns.index') }}" class="text-sm text-muted underline">← {{ $order?->number ?? 'Supplier returns' }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Return to supplier</h1>
        <p class="text-muted">For {{ $activeCompany->name }}. The supplier's credit note is recorded with accounting later.</p>
    </header>

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2" x-data="{ reason: @js(old('reason', '')) }">
        @if ($order)<input type="hidden" name="purchase_order_id" value="{{ $order->id }}">@endif
        <x-select name="supplier_id" label="Supplier" required placeholder="Choose…" :options="$suppliers" :value="$order?->supplier_id" />
        <x-select name="location_id" label="From" required :options="$locations" :value="$order?->location_id ?? array_key_first($locations)" data-location />
        <x-select name="reason" label="Reason" required placeholder="Choose…" :options="$reasons" x-model="reason" />
        <x-textarea name="note" label="Note" rows="2" maxlength="2000" class="sm:col-span-2" x-bind:required="reason === 'other'" hint="E.g. RMA number or who agreed the return." />
    </section>

    @include('stock.partials.line-editor', ['mode' => 'out'])

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
        <div class="mx-auto flex max-w-3xl justify-end">
            <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Post return</button>
        </div>
    </div>
</form>
@endsection
