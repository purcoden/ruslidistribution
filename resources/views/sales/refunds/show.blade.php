@extends('layouts.app')

@section('title', $refund->number)

@section('content')
@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Modules\Sales\Models\RefundRequest;
    use App\Support\Money;
    $quantity = fn (array $l) => old("quantities.{$l['line']->id}", $l['asked'] > 0 ? (float) min($l['asked'], $l['left']) : '');
@endphp
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <a href="{{ route('sales.refunds.index') }}" class="text-sm text-muted underline">← Refunds</a>
        <h1 class="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $refund->number }}</span> <x-status :tone="$refund->statusTone()">{{ $refund->statusLabel() }}</x-status></h1>
        <p class="text-muted">
            @if ($refund->customer)<a href="{{ route('customers.show', $refund->customer) }}" class="font-medium text-ink underline">{{ $refund->customer->name }}</a>@else Walk-in customer @endif
            · order <a href="{{ route('sales.orders.show', $refund->order) }}" class="font-mono font-medium text-ink underline">{{ $refund->order->number }}</a>
            · {{ $refund->created_at->format('d/m/Y H:i') }}{{ $refund->creator ? ' · entered by '.$refund->creator->name : '' }}
        </p>
    </header>

    @error('refund')<p class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">{{ $message }}</p>@enderror

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="asked-title">
        <h2 id="asked-title" class="border-b border-line px-4 py-3 font-semibold">{{ $refund->reasonLabel() }}</h2>
        <ul class="divide-y divide-line text-sm">
            @foreach ($refund->lines as $line)
                <li class="flex items-start justify-between gap-4 px-4 py-3">
                    <div class="min-w-0">
                        <p class="font-semibold">{{ $line->invoiceLine->description }}</p>
                        <p class="text-[13px] text-muted"><span class="font-mono">{{ $line->invoiceLine->sku }}</span>@if ($refund->reason === RefundRequest::CHANGED_MIND) · {{ ($d = $days[$line->invoiceLine->variant_id] ?? null) ? "sold with {$d} days to change their mind" : 'not refundable for a change of mind' }}@endif</p>
                    </div>
                    <span class="shrink-0 tabular-nums">{{ StockLedger::qty($line->quantity) }} {{ $line->invoiceLine->unit_name }}</span>
                </li>
            @endforeach
        </ul>
        @if ($refund->details || $refund->photos || $refund->conditions || $refund->staff_note)
            <div class="grid gap-4 border-t border-line p-4 text-sm">
                @if ($refund->details)<p class="whitespace-pre-line">{{ $refund->details }}</p>@endif
                @if ($refund->photos)
                    <ul class="flex flex-wrap gap-3">
                        @foreach (array_keys($refund->photos) as $i)
                            <li><a href="{{ route('sales.refunds.photo', [$refund, $i]) }}" target="_blank" rel="noopener"><img src="{{ route('sales.refunds.photo', [$refund, $i]) }}" alt="Photo {{ $i + 1 }} from the customer" class="size-28 rounded-lg border border-line object-cover"></a></li>
                        @endforeach
                    </ul>
                @endif
                @if ($refund->conditions)
                    <div><p class="text-muted">The customer confirmed:</p><ul class="mt-1 list-disc pl-5">@foreach (explode("\n", $refund->conditions) as $condition)<li>{{ $condition }}</li>@endforeach</ul></div>
                @endif
                @if ($refund->staff_note)<p><span class="text-muted">Note to the customer:</span> {{ $refund->staff_note }}</p>@endif
            </div>
        @endif
    </section>

    @if ($refund->status === 'refunded')
        <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-4">
            <div><dt class="text-muted">Credited</dt><dd class="text-lg font-bold tabular-nums">{{ Money::format($refund->credited) }}</dd></div>
            <div><dt class="text-muted">Paid back</dt><dd class="text-lg font-bold tabular-nums">{{ Money::format($refund->paid_back) }}</dd></div>
            <div><dt class="text-muted">How</dt><dd class="font-medium">{{ $refund->methodLabel() }}</dd></div>
            <div><dt class="text-muted">By</dt><dd class="font-medium">{{ $refund->decider?->name ?? '—' }}, {{ $refund->decided_at->format('d/m/Y') }}</dd></div>
            <div class="col-span-full"><dt class="text-muted">Credit {{ Str::plural('note', $refund->creditNotes->count()) }}</dt><dd class="flex flex-wrap gap-3">@foreach ($refund->creditNotes as $note)<a href="{{ route('sales.invoices.show', $note) }}" class="font-mono font-semibold text-brand-700 hover:underline">{{ $note->number }}</a>@endforeach</dd></div>
        </dl>
    @elseif ($refund->isOpen() && $canManage)
        <form method="POST" action="{{ route('sales.refunds.pay', $refund) }}" class="overflow-hidden rounded-xl border border-line bg-white"
              x-data="{ restock: {{ old('restock', $refund->reason === RefundRequest::CHANGED_MIND ? '1' : '0') ? 'true' : 'false' }}, q: @js($lines->mapWithKeys(fn ($l) => [$l['line']->id => (string) $quantity($l)])), each: @js($lines->mapWithKeys(fn ($l) => [$l['line']->id => (float) $l['line']->total / (float) $l['line']->quantity])),
                        get total() { return Object.keys(this.each).reduce((sum, id) => sum + (Number(this.q[id]) || 0) * this.each[id], 0) } }"
              data-confirm-title="Refund {{ $refund->number }}?" data-confirm-message="A credit note is issued and the payment is recorded. This can’t be undone. {{ $online ? 'A card (Square) or PayPal refund is sent straight away. For any other way, send the money yourself.' : 'Send the money yourself: the app doesn’t move it.' }}" data-confirm-ok="Refund" data-loading-text="Refunding…" data-error-title="Check the refund">
            @csrf
            <div class="border-b border-line px-4 py-3"><h2 class="font-semibold">Pay the refund</h2><p class="text-sm text-muted">{{ $refund->status === 'approved' ? 'The customer knows it is approved.' : 'Do this when the goods are back, or straight away.' }}</p></div>
            <ul class="divide-y divide-line">
                @foreach ($lines as $l)
                    <li class="grid grid-cols-[1fr_6rem] items-center gap-3 px-4 py-3 sm:grid-cols-[1fr_8rem]">
                        <label for="q-{{ $l['line']->id }}" class="min-w-0"><span class="block font-medium">{{ $l['line']->description }}</span><span class="block text-[13px] text-muted">{{ $l['line']->variant_id ? 'up to '.StockLedger::qty($l['left']).' '.$l['line']->unit_name.' · ' : 'fee · ' }}{{ Money::format((float) $l['line']->total / (float) $l['line']->quantity) }}{{ $l['line']->variant_id ? ' each' : '' }}</span></label>
                        <input id="q-{{ $l['line']->id }}" type="number" name="quantities[{{ $l['line']->id }}]" value="{{ $quantity($l) }}" x-model="q[{{ $l['line']->id }}]" min="0" max="{{ $l['left'] }}" step="any" inputmode="decimal" placeholder="0" class="h-11 w-full rounded-lg border border-line bg-white px-3 text-right focus:border-brand-600 focus:ring-0">
                    </li>
                @endforeach
            </ul>
            <div class="grid gap-4 border-t border-line p-4">
                <p class="flex items-baseline justify-between gap-4"><span class="font-medium">Refund, incl. GST</span><span class="text-xl font-bold tabular-nums" x-text="'$' + total.toLocaleString('en-AU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span></p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-select name="method" label="Pay back by" required placeholder="Choose how" :options="$methods" :value="$paidWith" hint="What isn’t paid yet is just taken off the invoice." />
                    <x-field name="note" label="Note to the customer" maxlength="500" placeholder="Optional" />
                </div>
                <label class="flex min-h-11 items-center justify-between gap-4 text-sm font-medium">
                    <span>Put the goods back in stock<span class="block text-[13px] font-normal text-muted">Only when they can be sold again. Batch-tracked items: by stock adjustment.</span></span>
                    <span><input type="hidden" name="restock" value="0"><input type="checkbox" name="restock" value="1" x-model="restock" class="switch"></span>
                </label>
                <div x-show="restock" x-cloak><x-select name="location_id" label="Back to" :options="$locations->pluck('name', 'id')->all()" :value="$locations->first()?->id" /></div>
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Refund</button></div>
            </div>
        </form>

        <section class="grid gap-5 rounded-xl border border-line bg-white p-4" aria-label="Answer without paying">
            @if ($refund->status === 'requested')
                <form method="POST" action="{{ route('sales.refunds.approve', $refund) }}" class="grid items-end gap-3 sm:grid-cols-[1fr_auto]" data-no-confirm data-loading-text="Saving…">
                    @csrf
                    <x-field name="approve_note" label="Approve, but wait for the goods first" maxlength="500" placeholder="Where and how to send them back" />
                    <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas">Approve</button>
                </form>
            @endif
            <form method="POST" action="{{ route('sales.refunds.decline', $refund) }}" class="grid items-end gap-3 sm:grid-cols-[1fr_auto]" data-confirm-title="Decline {{ $refund->number }}?" data-confirm-message="The customer gets an email with your reason." data-confirm-ok="Decline" data-danger data-error-title="Check the reason">
                @csrf
                <x-field name="decline_note" label="Decline" maxlength="500" required placeholder="Why, in words for the customer" />
                <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold text-red-700 hover:bg-red-50">Decline</button>
            </form>
        </section>
    @endif
</div>
@endsection
