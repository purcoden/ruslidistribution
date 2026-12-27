@extends('layouts.app')

@section('title', $order->number)

@section('content')
@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
    $bar = $can['decide'];
@endphp
<div class="mx-auto flex max-w-4xl flex-col gap-5 {{ $bar ? 'pb-28' : '' }}">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('sales.orders.index') }}" class="text-sm text-muted underline">← Sales orders</a>
            <h1 class="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $order->number }}</span> <x-status :tone="$progress && $order->status === 'completed' && ! $progress['done'] ? 'info' : $order->statusTone()">{{ $progress && $order->status !== 'pending' ? $progress['label'] : $order->statusLabel() }}</x-status></h1>
            <p class="text-muted">
                @if ($order->customer)<a href="{{ route('customers.show', $order->customer) }}" class="font-medium text-ink underline">{{ $order->customer->name }}</a>@else Walk-in customer @endif
                · {{ $order->order_date->format('d/m/Y') }} · {{ \App\Modules\Sales\Models\SalesOrder::CHANNELS[$order->channel] }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('sales.orders.pdf', $order) }}" target="_blank" rel="noopener" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Confirmation PDF</a>
            @if ($can['dispatch'] && ! ($can['move'] && $progress['current'] === 'ready'))<a href="{{ route('sales.orders.dispatch', $order) }}" @class(['flex min-h-11 items-center rounded-lg px-4 text-sm font-semibold', 'border border-line bg-white hover:bg-canvas' => $order->awaitsPayment() || $can['move'], 'bg-brand-600 text-white hover:bg-brand-700' => ! $order->awaitsPayment() && ! $can['move']])>Dispatch</a>@endif
            @if ($can['pay'] && ! $order->awaitsPayment())<a href="{{ route('sales.payments.create', ['order' => $order->id]) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Record payment</a>@endif
            @if ($can['refund'])<a href="{{ route('sales.refunds.create', $order) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Refund</a>@endif
            @if ($can['edit'])<a href="{{ route('sales.orders.edit', $order) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Change</a>@endif
            @if ($can['cancel'])
                <form method="POST" action="{{ route('sales.orders.cancel', $order) }}" data-confirm-title="Cancel {{ $order->number }}?" data-confirm-message="The stock held for this order is freed. Nothing has been delivered yet." data-confirm-ok="Cancel order" data-danger>
                    @csrf
                    <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold text-red-700 hover:bg-red-50">Cancel order</button>
                </form>
            @endif
        </div>
    </header>

    @if ($order->status === 'pending')
        <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status"><strong>Waiting for approval:</strong> {{ $order->approval_reason }}.</p>
    @elseif ($order->status === 'rejected')
        <p class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="status"><strong>Rejected</strong> by {{ $order->decider?->name }}{{ $order->decision_note ? ': '.$order->decision_note : '.' }}</p>
    @elseif ($order->approval_reason)
        <p class="rounded-lg border border-line bg-white px-4 py-3 text-sm text-muted" role="status">Was held for: {{ $order->approval_reason }}. Approved by {{ $order->decider?->name }}.</p>
    @endif

    @if ($progress)
        @php
            $step = $progress['current'];
            $making = collect($progress['steps'])->firstWhere('key', 'making')['label'];
            $onTheWay = $notes->where('status', 'dispatched');
            $button = 'inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-semibold';
        @endphp
        <section class="rounded-xl border border-line bg-white p-4 sm:p-5" aria-label="Order progress">
            <x-order-progress :progress="$progress" :photos="$photos">
                @if (($can['move'] || ($can['deliver'] && $onTheWay->isNotEmpty())) && ! $progress['done'])
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($can['move'])
                            @if ($step === 'ready')
                                <a href="{{ route('sales.orders.dispatch', $order) }}" class="{{ $button }} bg-brand-600 text-white hover:bg-brand-700">Dispatch</a>
                            @else
                                <form method="POST" action="{{ route('sales.orders.progress', $order) }}" data-no-confirm data-loading-text="Saving…">
                                    @csrf
                                    <button name="step" value="{{ $step === 'making' ? 'ready' : 'making' }}" class="{{ $button }} bg-brand-600 text-white hover:bg-brand-700">{{ $step === 'making' ? 'Mark as ready' : 'Start '.mb_strtolower($making) }}</button>
                                </form>
                            @endif
                            @if (in_array($step, ['making', 'ready'], true))
                                <form method="POST" action="{{ route('sales.orders.progress', $order) }}" data-no-confirm data-loading-text="Saving…">
                                    @csrf
                                    <button name="step" value="{{ $step === 'ready' ? 'making' : 'preparing' }}" class="{{ $button }} border border-line bg-white hover:bg-canvas">Back a step</button>
                                </form>
                            @endif
                        @elseif ($onTheWay->count() === 1)
                            <form method="POST" action="{{ route('sales.deliveries.delivered', $onTheWay->first()) }}" data-confirm-title="{{ $order->delivery_method === 'pickup' ? 'Collected by the customer?' : 'Delivered?' }}" data-confirm-message="{{ $onTheWay->first()->number }} is closed." data-confirm-ok="Yes">
                                @csrf
                                <input type="hidden" name="from_order" value="1">
                                <button class="{{ $button }} bg-brand-600 text-white hover:bg-brand-700">{{ $order->delivery_method === 'pickup' ? 'Mark as collected' : 'Mark as delivered' }}</button>
                            </form>
                        @else
                            <a href="#dn-title" class="{{ $button }} border border-line bg-white hover:bg-canvas">{{ $onTheWay->count() }} deliveries on the way</a>
                        @endif
                    </div>
                @endif
            </x-order-progress>
        </section>
    @endif

    @if ($order->awaitsPayment())
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            <p><strong>Paid before delivery:</strong> {{ Money::format($order->outstanding()) }} still to come. Dispatch opens once the payment is recorded.</p>
            @if ($can['pay'])<a href="{{ route('sales.payments.create', ['order' => $order->id]) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Record payment</a>@endif
        </div>
    @endif

    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-3">
        <div><dt class="text-muted">Delivery date</dt><dd class="font-medium">{{ $order->delivery_date?->format('d/m/Y') ?? 'Not set' }}</dd></div>
        <div><dt class="text-muted">Payment terms</dt><dd class="font-medium">{{ $order->payment_term_name ?? '—' }}</dd></div>
        @if ($order->payment_method)<div><dt class="text-muted">Customer pays by</dt><dd class="font-medium">{{ \App\Modules\Sales\Support\SalesOrderService::PAYMENT_METHODS[$order->payment_method] ?? $order->payment_method }}</dd></div>@endif
        <div><dt class="text-muted">Customer’s PO</dt><dd class="font-medium">{{ $order->customer_reference ?? '—' }}</dd></div>
        <div class="col-span-2 sm:col-span-3"><dt class="text-muted">Deliver to</dt><dd class="font-medium">@if ($order->destinations->count() > 1){{ $order->destinations->count() }} addresses, listed with their items below @else{{ $order->delivery_method === 'pickup' ? 'Pick-up from the warehouse' : ($order->delivery_address ?? 'No address (collect or add later)') }}@if ($order->destinations->first()?->contact())<span class="block font-normal text-muted">{{ $order->destinations->first()->contact() }}</span>@endif @if ($order->destinations->first()?->instructions)<span class="block font-normal text-muted">{{ $order->destinations->first()->instructions }}</span>@endif @endif @if ($order->delivery_instructions)<span class="block font-normal text-muted">{{ $order->delivery_instructions }}</span>@endif</dd></div>
        <div><dt class="text-muted">Taken by</dt><dd class="font-medium">{{ $order->creator?->name ?? '—' }}</dd></div>
        @if ($order->notes)<div class="col-span-2"><dt class="text-muted">Notes</dt><dd class="whitespace-pre-line">{{ $order->notes }}</dd></div>@endif
    </dl>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="lines-title">
        <div class="flex items-baseline justify-between gap-3 border-b border-line px-4 py-3">
            <h2 id="lines-title" class="font-semibold">Items <span class="text-sm font-normal text-muted">· {{ $order->lines->count() }}</span></h2>
            <span class="text-xs text-muted">Prices {{ $activeCompany->gst_registered ? ($activeCompany->prices_include_gst ? 'incl. GST' : 'excl. GST') : '(no GST)' }}</span>
        </div>
        <ul class="divide-y divide-line">
            @foreach ($order->lines->sortBy(fn ($l) => [$order->destinations->search(fn ($d) => $d->id === $l->destination_id), $l->sort]) as $line)
                @if ($order->destinations->count() > 1 && ($loop->first || $line->destination_id !== $at))
                    @php($to = $order->destinations->firstWhere('id', $line->destination_id))
                    <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 bg-canvas px-4 py-3 text-sm">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $to->recipient }}</p>
                            <p>{{ $to->oneLine() }}</p>
                            @if ($to->contact())<p class="text-muted">{{ $to->contact() }}</p>@endif
                            @if ($to->instructions)<p class="text-muted">{{ $to->instructions }}</p>@endif
                        </div>
                        <p class="text-muted">{{ (float) $to->delivery_fee > 0 ? 'Delivery '.Money::format((float) $to->delivery_fee + (float) $to->delivery_gst) : 'Free delivery' }}</p>
                    </li>
                @endif
                @php($at = $line->destination_id)
                <li class="grid gap-1 px-4 py-3 sm:grid-cols-[1fr_auto] sm:gap-4">
                    <div class="min-w-0">
                        <p class="truncate font-semibold">{{ $line->description }}</p>
                        <p class="text-[13px] text-muted">
                            <span class="font-mono">{{ $line->sku }}</span> · {{ StockLedger::qty($line->quantity) }} {{ $line->unit_name }}@if ($line->unit_factor > 1) (× {{ $line->unit_factor }})@endif
                            @ {{ Money::format($line->unit_price) }}
                            @if ($line->price_source === 'manual') · <span class="font-medium text-amber-700">price changed by hand (quoted {{ Money::format($line->list_price) }})</span>@endif
                        </p>
                        @if ((float) $line->deal_discount > 0)<p class="text-[13px] text-emerald-700">{{ $line->deal_label }}: −{{ Money::format($line->deal_discount) }}</p>@endif
                        @if ((float) $line->points_discount > 0)<p class="text-[13px] text-muted">−{{ Money::format($line->points_discount) }} with points</p>@endif
                        @if ((float) $line->shipped_base > 0)<p class="text-[13px] text-emerald-700">Delivered {{ StockLedger::qty($line->shipped_base) }} of {{ StockLedger::qty($line->quantity_base) }}</p>@endif
                    </div>
                    <p class="font-semibold tabular-nums sm:text-right">{{ Money::format($line->total) }}</p>
                </li>
            @endforeach
        </ul>
        <dl class="ml-auto grid max-w-xs gap-1 border-t border-line px-4 py-3 text-sm">
            @if ((float) $order->delivery_fee > 0)
                <div class="flex justify-between"><dt class="text-muted">Goods</dt><dd class="tabular-nums">{{ Money::format((float) $order->subtotal - (float) $order->delivery_fee) }}</dd></div>
                <div class="flex justify-between"><dt class="text-muted">Delivery <span class="text-xs">({{ Money::format((float) $order->delivery_fee + (float) $order->delivery_gst) }} with GST)</span></dt><dd class="tabular-nums">{{ Money::format($order->delivery_fee) }}</dd></div>
            @endif
            <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd class="tabular-nums">{{ Money::format($order->subtotal) }}</dd></div>
            @if ($order->points_used > 0)<p class="text-xs text-muted">Includes {{ Money::format($order->points_discount) }} off with {{ number_format($order->points_used) }} points.</p>@endif
            @if ((float) $order->discount_percent > 0)<p class="text-xs text-muted">Includes {{ (float) $order->discount_percent }}% off{{ $order->promo_code ? ' with promo code '.$order->promo_code : '' }}.</p>@endif
            @if ($activeCompany->gst_registered)<div class="flex justify-between"><dt class="text-muted">GST</dt><dd class="tabular-nums">{{ Money::format($order->gst) }}</dd></div>@endif
            <div class="flex justify-between text-base font-bold"><dt>Total</dt><dd class="tabular-nums">{{ Money::format($order->total) }}</dd></div>
            @foreach ($order->payments as $payment)
                <div class="flex justify-between"><dt class="text-muted">{{ $payment->amount < 0 ? 'Refunded' : 'Paid' }} {{ $payment->paid_on->format('d/m/Y') }}</dt><dd class="whitespace-nowrap tabular-nums">{{ $payment->amount < 0 ? '+' : '−' }}{{ Money::format(abs((float) $payment->amount)) }}</dd></div>
            @endforeach
            @if ($order->payments->isNotEmpty())<div class="flex justify-between font-semibold"><dt>Still to pay</dt><dd class="tabular-nums">{{ Money::format($order->outstanding()) }}</dd></div>@endif
        </dl>
    </section>

    @if ($notes->isNotEmpty())
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="dn-title">
            <h2 id="dn-title" class="border-b border-line px-4 py-3 font-semibold">Deliveries & invoices</h2>
            <ul class="divide-y divide-line text-sm">
                @foreach ($notes as $n)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                        <span><a href="{{ route('sales.deliveries.show', $n) }}" class="font-mono font-semibold hover:underline">{{ $n->number }}</a> <span class="text-muted">· {{ $n->dispatched_at->format('d/m/Y') }} · {{ $n->statusLabel() }}</span></span>
                        @if ($n->invoice && auth()->user()->can('invoices.view'))<a href="{{ route('sales.invoices.show', $n->invoice) }}" class="font-mono font-semibold text-brand-700 hover:underline">{{ $n->invoice->number }} · {{ Money::format($n->invoice->total) }}</a>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($order->refunds->isNotEmpty() && auth()->user()->can('invoices.view'))
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="rf-title">
            <h2 id="rf-title" class="border-b border-line px-4 py-3 font-semibold">Refunds</h2>
            <ul class="divide-y divide-line text-sm">
                @foreach ($order->refunds as $refund)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                        <span><a href="{{ route('sales.refunds.show', $refund) }}" class="font-mono font-semibold hover:underline">{{ $refund->number }}</a> <span class="text-muted">· {{ $refund->created_at->format('d/m/Y') }} · {{ $refund->reasonLabel() }}</span></span>
                        <x-status :tone="$refund->statusTone()">{{ $refund->statusLabel() }}</x-status>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($can['decide'])
        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
            <div class="mx-auto flex max-w-4xl flex-wrap items-center justify-end gap-2">
                <form method="POST" action="{{ route('sales.orders.reject', $order) }}" x-data="{ note: '' }" data-confirm-title="Reject {{ $order->number }}?" data-confirm-message="The order is closed and its stock is freed. The person who took it is told." data-confirm-ok="Reject" data-danger>
                    @csrf
                    <input name="note" x-model="note" maxlength="300" placeholder="Reason (optional)" aria-label="Reason" class="mr-2 h-11 w-44 rounded-lg border border-line px-3 text-sm focus:border-brand-600 focus:ring-0 max-sm:hidden">
                    <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold text-red-700 hover:bg-red-50">Reject</button>
                </form>
                <form method="POST" action="{{ route('sales.orders.approve', $order) }}" data-confirm-title="Approve {{ $order->number }}?" data-confirm-message="{{ $order->approval_reason }}." data-confirm-ok="Approve">
                    @csrf
                    <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Approve</button>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
