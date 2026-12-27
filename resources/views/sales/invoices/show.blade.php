@extends('layouts.app')

@section('title', $invoice->number)

@section('content')
@php use App\Modules\Inventory\Support\StockLedger; use App\Support\Money; use App\Modules\Sales\Models\Payment; @endphp
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('sales.invoices.index') }}" class="text-sm text-muted underline">← Invoices</a>
            <h1 class="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $invoice->number }}</span> <x-status :tone="$invoice->statusTone()">{{ $invoice->statusLabel() }}</x-status></h1>
            <p class="text-muted">{{ $invoice->customer_name ?? 'Walk-in' }} · {{ $invoice->invoice_date->format('d/m/Y') }}
                @if ($invoice->order && auth()->user()->can('orders.view')) · <a href="{{ route('sales.orders.show', $invoice->order) }}" class="font-mono underline">{{ $invoice->order->number }}</a>@endif
                @if ($invoice->original) · against <a href="{{ route('sales.invoices.show', $invoice->original) }}" class="font-mono underline">{{ $invoice->original->number }}</a>@endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('sales.invoices.pdf', $invoice) }}" target="_blank" rel="noopener" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">PDF</a>
            @if ($canManage && ! $invoice->isCreditNote())
                <button type="button" x-data @click="document.getElementById('email-invoice').open = true; document.getElementById('email').focus()" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Email</button>
            @endif
            @if ($canManage && ! $invoice->isCreditNote())
                @if ($invoice->balance() > 0 && $invoice->customer_id)<a href="{{ route('sales.payments.create', ['customer' => $invoice->customer_id]) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Record payment</a>@endif
                <a href="{{ route('sales.invoices.credit', $invoice) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Credit note</a>
            @endif
        </div>
    </header>

    @if ($canManage && ! $invoice->isCreditNote())
        <details id="email-invoice" class="rounded-xl border border-line bg-white open:block" @if ($errors->has('email')) open @endif>
            <summary class="flex min-h-11 cursor-pointer items-center px-5 text-sm text-muted">{{ $invoice->emailed_at ? 'Emailed '.$invoice->emailed_at->format('j M Y, g:i a') : 'Not emailed yet' }}@if ($invoice->reminded_at) · last reminder {{ $invoice->reminded_at->format('j M Y') }}@endif</summary>
            <form method="POST" action="{{ route('sales.invoices.email', $invoice) }}" class="grid items-start gap-3 px-5 pb-5 sm:grid-cols-[1fr_auto]" data-no-confirm data-loading-text="Sending…" data-error-title="Check the address">
                @csrf
                <x-field name="email" label="Send to" type="email" required :value="$email" hint="With the invoice as a PDF." />
                <button class="min-h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700 sm:mt-[1.65rem]">Send invoice</button>
            </form>
        </details>
    @endif

    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-4">
        @unless ($invoice->isCreditNote())
            <div><dt class="text-muted">Due</dt><dd @class(['font-medium', 'text-red-700' => $invoice->isOverdue()])>{{ $invoice->due_date->format('d/m/Y') }}</dd></div>
            <div><dt class="text-muted">Terms</dt><dd class="font-medium">{{ $invoice->payment_term_name ?? '—' }}</dd></div>
            <div><dt class="text-muted">Paid</dt><dd class="font-medium tabular-nums">{{ Money::format($invoice->amount_paid) }}</dd></div>
            <div><dt class="text-muted">Owing</dt><dd class="font-semibold tabular-nums">{{ Money::format(max(0, $invoice->balance())) }}</dd></div>
        @endunless
        @if ($invoice->customer_abn)<div><dt class="text-muted">Customer ABN</dt><dd class="font-medium">{{ $invoice->customer?->formattedAbn() ?? $invoice->customer_abn }}</dd></div>@endif
        @if ($invoice->notes)<div class="col-span-2 sm:col-span-4"><dt class="text-muted">Reason</dt><dd>{{ $invoice->notes }}</dd></div>@endif
    </dl>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="lines-title">
        <h2 id="lines-title" class="border-b border-line px-4 py-3 font-semibold">Items <span class="text-sm font-normal text-muted">· {{ $invoice->lines->count() }}</span></h2>
        <ul class="divide-y divide-line">
            @foreach ($invoice->lines as $line)
                <li class="grid gap-1 px-4 py-3 sm:grid-cols-[1fr_auto] sm:gap-4">
                    <div class="min-w-0"><p class="truncate font-semibold">{{ $line->description }}</p>
                        <p class="text-[13px] text-muted"><span class="font-mono">{{ $line->sku }}</span> · {{ StockLedger::qty($line->quantity) }} {{ $line->unit_name }} @ {{ Money::format($line->unit_price) }}@if ((float) $line->tax_rate > 0) · GST {{ rtrim(rtrim(number_format($line->tax_rate, 2), '0'), '.') }}%@endif @if ((float) $line->deal_discount > 0) · {{ $line->deal_label }}, −{{ Money::format($line->deal_discount) }} @endif @if ((float) $line->points_discount > 0) · −{{ Money::format($line->points_discount) }} with points @endif</p></div>
                    <p class="font-semibold tabular-nums sm:text-right">{{ Money::format($line->total) }}</p>
                </li>
            @endforeach
        </ul>
        <dl class="ml-auto grid max-w-xs gap-1 border-t border-line px-4 py-3 text-sm">
            <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd class="tabular-nums">{{ Money::format($invoice->subtotal) }}</dd></div>
            @if ($activeCompany->gst_registered)<div class="flex justify-between"><dt class="text-muted">GST</dt><dd class="tabular-nums">{{ Money::format($invoice->gst) }}</dd></div>@endif
            <div class="flex justify-between text-base font-bold"><dt>Total</dt><dd class="tabular-nums">{{ Money::format($invoice->total) }}</dd></div>
        </dl>
    </section>

    @if ($invoice->allocations->isNotEmpty() || $invoice->creditNotes->isNotEmpty())
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="hist-title">
            <h2 id="hist-title" class="border-b border-line px-4 py-3 font-semibold">Payments & credits</h2>
            <ul class="divide-y divide-line text-sm">
                @foreach ($invoice->allocations as $a)
                    <li class="flex items-center justify-between gap-3 px-4 py-3"><span><span class="font-mono font-semibold">{{ $a->payment->number }}</span> <span class="text-muted">· {{ $a->payment->paid_on->format('d/m/Y') }} · {{ Payment::METHODS[$a->payment->method] }}</span></span><span class="tabular-nums">{{ Money::format($a->amount) }}</span></li>
                @endforeach
                @foreach ($invoice->creditNotes as $c)
                    <li><a href="{{ route('sales.invoices.show', $c) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-canvas/50"><span><span class="font-mono font-semibold">{{ $c->number }}</span> <span class="text-muted">· credit note {{ $c->invoice_date->format('d/m/Y') }}</span></span><span class="tabular-nums">−{{ Money::format($c->total) }}</span></a></li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
