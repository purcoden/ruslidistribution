@extends('layouts.app')

@section('title', 'Record payment')

@section('content')
@php use App\Support\Money; use App\Modules\Sales\Models\Payment; @endphp
<div class="mx-auto flex max-w-3xl flex-col gap-5 pb-28">
    <header>
        <a href="{{ $order ? route('sales.orders.show', $order) : route('sales.payments.index') }}" class="text-sm text-muted underline">← {{ $order?->number ?? 'Payments' }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Record payment</h1>
        <p class="text-muted">{{ $order ? "{$customer->name} · for order {$order->number}. Its invoice is marked paid when the goods are dispatched." : 'Leave the invoice boxes empty to pay the oldest invoices first.' }}</p>
    </header>

    @unless ($order)
    <form method="GET" action="{{ route('sales.payments.create') }}" class="rounded-xl border border-line bg-white p-4">
        <label class="flex flex-col gap-1.5"><span class="text-sm font-medium">Customer</span>
            <select name="customer" onchange="this.form.submit()" class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                <option value="">Choose a customer who owes money…</option>
                @foreach ($customers as $c)<option value="{{ $c->id }}" @selected($customer?->id === $c->id)>{{ $c->name }}</option>@endforeach
            </select></label>
    </form>
    @endunless

    @if ($customer)
        <form method="POST" action="{{ route('sales.payments.store') }}" class="grid gap-4" x-data="{ amount: @js((string) old('amount', $order ? number_format($order->outstanding(), 2, '.', '') : '')) }" data-no-confirm data-loading-text="Saving…" data-error-title="Check the payment">
            @csrf
            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
            @if ($order)<input type="hidden" name="sales_order_id" value="{{ $order->id }}">@endif
            <section class="grid gap-4 rounded-xl border border-line bg-white p-4 sm:grid-cols-2">
                <x-field name="amount" label="Amount received ($)" type="number" min="0" step="0.01" inputmode="decimal" required x-model="amount" />
                <x-field name="paid_on" label="Date received" type="date" required :value="today()->toDateString()" max="{{ today()->toDateString() }}" />
                <x-select name="method" label="Method" :options="Payment::METHODS" value="bank_transfer" required />
                <x-field name="reference" label="Reference" :value="$order?->number" maxlength="80" hint="Bank reference or cheque number." />
            </section>

            @unless ($order)
            <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="open-title">
                <div class="flex items-baseline justify-between gap-3 border-b border-line px-4 py-3">
                    <h2 id="open-title" class="font-semibold">Open invoices</h2>
                    @if ($credit > 0)<span class="text-xs text-muted">Already {{ Money::format($credit) }} in credit</span>@endif
                </div>
                @if ($open->isEmpty())
                    <p class="px-4 py-8 text-center text-sm text-muted">{{ $customer->name }} has nothing to pay. The amount is kept as credit.</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($open as $i)
                            <li class="grid gap-2 px-4 py-3 sm:grid-cols-[1fr_9rem] sm:items-center">
                                <div class="min-w-0 text-sm"><p class="font-mono font-semibold">{{ $i->number }}</p>
                                    <p class="text-[13px] text-muted">Due {{ $i->due_date->format('d/m/Y') }} · owing {{ Money::format($i->balance()) }}@if ($i->isOverdue()) · <span class="font-semibold text-red-700">overdue</span>@endif</p></div>
                                <input type="number" name="allocations[{{ $i->id }}]" value="{{ old("allocations.{$i->id}") }}" min="0" max="{{ $i->balance() }}" step="0.01" inputmode="decimal" placeholder="0.00"
                                       aria-label="Amount for {{ $i->number }}" class="h-11 w-full rounded-lg border border-line bg-white px-3 text-right focus:border-brand-600 focus:ring-0">
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            @endunless

            <x-field name="notes" label="Note" :value="null" maxlength="300" />

            <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
                <div class="mx-auto flex max-w-3xl justify-end"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Record payment</button></div>
            </div>
        </form>
    @endif
</div>
@endsection
