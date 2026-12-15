@extends('layouts.app')

@section('title', $order->number)

@section('content')
@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
    $cur = $order->currency;
    $bar = $can['submit'] || $can['approve'] || $can['receive'] || ($can['send'] && $order->status === 'approved');
    $sendOpen = $errors->has('email') || ($can['send'] && $order->status === 'approved' && request()->boolean('send'));
@endphp
<div class="mx-auto flex max-w-5xl flex-col gap-5 {{ $bar ? 'pb-24' : '' }}">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('purchasing.orders.index') }}" class="text-sm text-muted underline">← Purchase orders</a>
            <h1 class="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $order->number }}</span> <x-status :tone="$order->statusTone()">{{ $order->statusLabel() }}</x-status></h1>
            <p class="text-muted">
                @can('suppliers.view')<a href="{{ route('suppliers.show', $order->supplier) }}" class="font-medium text-ink underline">{{ $order->supplier->name }}</a>@else{{ $order->supplier->name }}@endcan
                · to {{ $order->location->name }} · {{ $order->company->name }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('purchasing.orders.pdf', $order) }}" target="_blank" rel="noopener" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">PDF</a>
            @if ($can['edit'])
                <a href="{{ route('purchasing.orders.edit', $order) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Edit</a>
            @endif
            @if ($can['cancel'])
                <form method="POST" action="{{ route('purchasing.orders.cancel', $order) }}" data-confirm-title="Cancel {{ $order->number }}?" data-confirm-message="The order is kept as cancelled. Tell the supplier if it was already sent." data-confirm-ok="Cancel order" data-danger>
                    @csrf
                    <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold text-red-700 hover:bg-red-50">Cancel</button>
                </form>
            @endif
            @if ($can['close'])
                <form method="POST" action="{{ route('purchasing.orders.close', $order) }}" data-confirm-title="Close {{ $order->number }}?" data-confirm-message="The items not yet received won't be expected any more." data-confirm-ok="Close order">
                    @csrf
                    <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Close</button>
                </form>
            @endif
        </div>
    </header>

    @if ($order->status === 'draft' && $order->decision_note)
        <p class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="status"><strong>Not approved:</strong> {{ $order->decision_note }}</p>
    @elseif ($order->status === 'awaiting_approval')
        <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">Waiting for approval: the total is above {{ Money::format($approvalLimit) }}.</p>
    @elseif ($order->status === 'draft' && $order->revision > 0)
        <p class="rounded-lg border border-line bg-white px-4 py-3 text-sm text-muted" role="status">Changed after approval (revision {{ $order->revision }}). Submit it again.</p>
    @endif

    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-3">
        <div><dt class="text-muted">Order date</dt><dd class="font-medium">{{ $order->order_date->format('j M Y') }}</dd></div>
        <div><dt class="text-muted">Expected</dt><dd class="font-medium">{{ $order->expected_date?->format('j M Y') ?? '—' }}</dd></div>
        <div><dt class="text-muted">Currency</dt><dd class="font-medium">{{ $cur }}@if ($order->isForeign()) · 1 AUD = {{ rtrim(rtrim(number_format($order->exchange_rate, 6), '0'), '.') }} {{ $cur }} (estimate)@endif</dd></div>
        <div><dt class="text-muted">Created</dt><dd class="font-medium">{{ $order->created_at->format('j M Y') }} · {{ $order->creator?->name }}</dd></div>
        <div><dt class="text-muted">Approved</dt><dd class="font-medium">{{ $order->approved_at ? $order->approved_at->format('j M Y').' · '.$order->approver?->name : '—' }}</dd></div>
        <div><dt class="text-muted">Sent</dt><dd class="font-medium">{{ $order->sent_at ? $order->sent_at->format('j M Y').($order->sent_to ? ' to '.$order->sent_to : ' (marked)') : '—' }}</dd></div>
        @if ($order->note)<div class="sm:col-span-3"><dt class="text-muted">Note to supplier</dt><dd class="whitespace-pre-line">{{ $order->note }}</dd></div>@endif
    </dl>

    @if ($can['send'])
        <details class="group rounded-xl border border-line bg-white" @if ($sendOpen) open @endif id="send">
            <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 font-semibold">
                {{ $order->sent_at ? 'Send again' : 'Send to supplier' }}
                <svg class="size-4 text-muted transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
            </summary>
            <form method="POST" action="{{ route('purchasing.orders.send', $order) }}" class="grid gap-4 border-t border-line p-5" data-loading-text="Sending…" data-error-title="Couldn't send"
                  data-confirm-title="Email {{ $order->number }}?" data-confirm-message="The PDF goes to the supplier, with a copy to {{ $order->creator?->name ?? 'the creator' }}." data-confirm-ok="Send">
                @csrf
                <x-field name="email" label="Supplier email" type="email" :value="$order->supplier->email" maxlength="190" />
                <x-textarea name="message" label="Message (optional)" rows="2" maxlength="2000" />
                <div class="flex flex-wrap gap-2">
                    <button name="mode" value="email" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Email PDF</button>
                    <button name="mode" value="manual" class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas"
                            data-confirm-title="Mark {{ $order->number }} as sent?" data-confirm-message="Use this when you sent the order another way." data-confirm-ok="Mark as sent">Mark as sent</button>
                </div>
            </form>
        </details>
    @endif

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="lines-title">
        <div class="flex items-baseline justify-between gap-3 border-b border-line px-4 py-3">
            <h2 id="lines-title" class="font-semibold">Items <span class="text-sm font-normal text-muted">· {{ $order->lines->count() }}</span></h2>
            <span class="text-xs text-muted">{{ $cur }}, ex GST</span>
        </div>
        <ul class="divide-y divide-line">
            @foreach ($order->lines as $line)
                @php($received = (float) $line->quantity_received)
                <li class="grid gap-1 px-4 py-3 sm:grid-cols-[1fr_auto] sm:gap-4">
                    <div class="min-w-0">
                        <p class="truncate font-semibold">{{ $line->variant->product->name }}@if ($line->variant->options) · {{ implode(' / ', $line->variant->options) }}@endif</p>
                        <p class="text-[13px] text-muted">
                            <span class="font-mono">{{ $line->variant->sku }}</span> ·
                            {{ StockLedger::qty($line->quantity) }} {{ $line->unit_name }}@if ($line->unit_factor > 1) (× {{ $line->unit_factor }})@endif
                            @ {{ Money::format($line->price, $cur, (float) $line->price == round((float) $line->price, 2) ? 2 : 4) }}
                            @if ((float) $line->discount_percent) · −{{ rtrim(rtrim(number_format($line->discount_percent, 2), '0'), '.') }}%@endif
                            · {{ $line->taxCode?->code }}
                        </p>
                        @if ($received > 0 || in_array($order->status, ['sent', 'approved', 'partially_received'], true))
                            <p @class(['text-[13px]', 'text-emerald-700' => $line->remaining() <= 0, 'text-muted' => $line->remaining() > 0])>
                                Received {{ StockLedger::qty($received) }} of {{ StockLedger::qty($line->quantity) }}
                            </p>
                        @endif
                    </div>
                    <p class="font-semibold tabular-nums sm:text-right">{{ Money::format($line->line_total, $cur) }}</p>
                </li>
            @endforeach
        </ul>
        <dl class="ml-auto grid max-w-xs gap-1 border-t border-line px-4 py-3 text-sm">
            <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd class="tabular-nums">{{ Money::format($order->subtotal, $cur) }}</dd></div>
            <div class="flex justify-between"><dt class="text-muted">GST</dt><dd class="tabular-nums">{{ Money::format($order->tax_total, $cur) }}</dd></div>
            <div class="flex justify-between text-base font-bold"><dt>Total</dt><dd class="tabular-nums">{{ Money::format($order->total, $cur) }}</dd></div>
            @if ($order->isForeign())<div class="flex justify-between text-muted"><dt>≈ in AUD</dt><dd class="tabular-nums">{{ Money::format($order->toAud((float) $order->total)) }}</dd></div>@endif
        </dl>
    </section>

    @if ($order->receipts->isNotEmpty() || $order->landedCosts->isNotEmpty())
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="history-title">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                <h2 id="history-title" class="font-semibold">Receipts & costs</h2>
                <div class="flex gap-3 text-sm font-semibold text-brand-700">
                    @if ($can['costs'])<a href="{{ route('purchasing.costs.create', $order) }}" class="underline">Add import costs</a>@endif
                    @if ($can['return'])<a href="{{ route('purchasing.returns.create', ['order' => $order->id]) }}" class="underline">Return to supplier</a>@endif
                </div>
            </div>
            <ul class="divide-y divide-line text-sm">
                @foreach ($order->receipts as $r)
                    <li>
                        <a href="{{ route('purchasing.receipts.show', $r) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-canvas/50">
                            <span><span class="font-mono font-semibold">{{ $r->number }}</span> <span class="text-muted">· received {{ $r->created_at->format('j M Y') }} by {{ $r->receiver?->name }}@if ($r->supplier_invoice) · invoice {{ $r->supplier_invoice }}@endif</span></span>
                            @if ($can['seeCosts'])<span class="tabular-nums">{{ Money::format($r->total_value) }}</span>@endif
                        </a>
                    </li>
                @endforeach
                @foreach ($order->landedCosts as $c)
                    <li>
                        <a href="{{ route('purchasing.costs.show', $c) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-canvas/50">
                            <span><span class="font-mono font-semibold">{{ $c->number }}</span> <span class="text-muted">· import costs, {{ strtolower(\App\Modules\Purchasing\Models\LandedCost::METHODS[$c->method]) }}</span></span>
                            <span class="tabular-nums">{{ Money::format($c->total_aud) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($bar)
        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-end gap-2" x-data="{ rejecting: false }">
                @if ($can['submit'])
                    <form method="POST" action="{{ route('purchasing.orders.submit', $order) }}" data-confirm-title="Submit {{ $order->number }}?" data-confirm-message="Orders above {{ Money::format($approvalLimit) }} go to an approver first." data-confirm-ok="Submit">
                        @csrf
                        <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Submit order</button>
                    </form>
                @elseif ($can['approve'])
                    <form x-show="rejecting" x-cloak method="POST" action="{{ route('purchasing.orders.reject', $order) }}" class="flex w-full gap-2 sm:w-auto sm:flex-1"
                          data-confirm-title="Send {{ $order->number }} back?" data-confirm-message="It goes back to draft and {{ $order->creator?->name ?? 'the creator' }} is told." data-confirm-ok="Send back" data-danger>
                        @csrf
                        <label for="decision_note" class="sr-only">Reason</label>
                        <input id="decision_note" name="decision_note" maxlength="255" placeholder="Reason (optional)" class="h-11 min-w-0 flex-1 rounded-lg border border-line px-3 focus:border-brand-600 focus:ring-0">
                        <button class="min-h-11 rounded-lg bg-red-600 px-4 text-sm font-semibold text-white hover:bg-red-700">Send back</button>
                    </form>
                    <button type="button" x-show="!rejecting" @click="rejecting = true; $nextTick(() => document.getElementById('decision_note').focus())" class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold text-red-700 hover:bg-red-50">Reject…</button>
                    <form method="POST" action="{{ route('purchasing.orders.approve', $order) }}" data-confirm-title="Approve {{ $order->number }}?" data-confirm-message="{{ Money::format($order->total, $cur) }} to {{ $order->supplier->name }}." data-confirm-ok="Approve">
                        @csrf
                        <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Approve</button>
                    </form>
                @else
                    @if ($can['send'] && $order->status === 'approved')
                        <a href="#send" @click="document.getElementById('send').open = true" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Send to supplier</a>
                    @endif
                    @if ($can['receive'])
                        <a href="{{ route('purchasing.receipts.create', $order) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Receive goods</a>
                    @endif
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
