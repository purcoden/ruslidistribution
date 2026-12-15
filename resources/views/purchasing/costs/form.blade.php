@extends('layouts.app')

@section('title', 'Import costs · '.$order->number)

@section('content')
@php
    use App\Modules\Purchasing\Models\LandedCost;
    use App\Support\Money;
    $cell = 'h-11 w-full rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0';
    $start = old('charges', [['type' => 'freight', 'description' => '', 'currency' => 'AUD', 'exchange_rate' => '', 'amount' => '']]);
    $received = $order->receipts->flatMap->lines;
@endphp
<form method="POST" action="{{ route('purchasing.costs.store', $order) }}" x-data="{ charges: @js(array_values($start)), currencies: @js(array_values(array_unique(['AUD', $order->currency]))) }"
      class="mx-auto flex max-w-3xl flex-col gap-5 pb-24" data-loading-text="Adding costs…" data-error-title="Check the costs"
      data-confirm-title="Add these import costs?" data-confirm-message="They are shared over the goods received and raise the average cost of what's still in stock." data-confirm-ok="Add costs">
    @csrf
    <header>
        <a href="{{ route('purchasing.orders.show', $order) }}" class="text-sm text-muted underline">← {{ $order->number }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Import costs</h1>
        <p class="text-muted">{{ $order->supplier->name }} · shared over {{ $received->count() }} received {{ str('line')->plural($received->count()) }} ({{ Money::format($received->sum('value')) }} at cost).</p>
    </header>

    <section class="grid gap-3 rounded-xl border border-line bg-white p-5" aria-labelledby="charges-title">
        <h2 id="charges-title" class="font-semibold">Costs</h2>
        <template x-for="(c, i) in charges" :key="i">
            <div class="grid grid-cols-2 gap-2 rounded-lg border border-line p-3 sm:grid-cols-[9rem_1fr_6rem_8rem_2.5rem] sm:items-end sm:border-0 sm:p-0">
                <label class="flex flex-col gap-1"><span class="text-xs text-muted">Type</span>
                    <select :name="`charges[${i}][type]`" x-model="c.type" class="{{ $cell }}">
                        @foreach (LandedCost::TYPES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1"><span class="text-xs text-muted">Description / invoice</span>
                    <input type="text" :name="`charges[${i}][description]`" x-model="c.description" maxlength="120" class="{{ $cell }}">
                </label>
                <label class="flex flex-col gap-1"><span class="text-xs text-muted">Currency</span>
                    <select :name="`charges[${i}][currency]`" x-model="c.currency" class="{{ $cell }}">
                        <template x-for="cur in currencies" :key="cur"><option :value="cur" x-text="cur"></option></template>
                    </select>
                </label>
                <label class="flex flex-col gap-1"><span class="text-xs text-muted">Amount ex GST</span>
                    <input type="number" :name="`charges[${i}][amount]`" x-model="c.amount" min="0.01" step="0.01" inputmode="decimal" required class="{{ $cell }} tabular-nums">
                </label>
                <button type="button" @click="charges.splice(i, 1)" x-show="charges.length > 1" class="flex size-11 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700" aria-label="Remove cost">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
                <label class="col-span-2 flex items-center gap-2 text-sm sm:col-span-5" x-show="c.currency !== 'AUD'">
                    <span class="text-muted">1 AUD =</span>
                    <input type="number" :name="`charges[${i}][exchange_rate]`" x-model="c.exchange_rate" min="0.000001" step="0.000001" inputmode="decimal" :required="c.currency !== 'AUD'" class="h-10 w-32 rounded-lg border border-line px-3 tabular-nums">
                    <span x-text="c.currency"></span>
                </label>
            </div>
        </template>
        <button type="button" @click="charges.push({ type: 'other', description: '', currency: 'AUD', exchange_rate: '', amount: '' })" class="justify-self-start text-sm font-semibold text-brand-700 underline">Add another cost</button>
        @error('charges')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
    </section>

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
        <x-select name="method" label="Share costs" required :options="LandedCost::METHODS" value="value" hint="By value suits most goods. Weight and volume use the sizes on each product." />
        <x-field name="import_gst" label="Import GST paid (AUD)" type="number" min="0" step="0.01" inputmode="decimal" hint="Recorded separately, not added to cost." />
        <x-textarea name="note" label="Note" rows="2" maxlength="2000" class="sm:col-span-2" />
    </section>

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
        <div class="mx-auto flex max-w-3xl justify-end">
            <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Add import costs</button>
        </div>
    </div>
</form>
@endsection
