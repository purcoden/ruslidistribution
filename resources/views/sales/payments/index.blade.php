@extends('layouts.app')

@section('title', 'Payments')

@section('content')
@php use App\Support\Money; use App\Modules\Sales\Models\Payment; @endphp
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="text-2xl font-bold tracking-tight">Payments</h1><p class="text-muted">Money received from customers.</p></div>
        @if ($canCreate)<a href="{{ route('sales.payments.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>Record payment</a>@endif
    </header>

    <x-section-tabs group="sales" active="sales.payments.index" />

    @if ($stranded->isNotEmpty())
        <section class="overflow-hidden rounded-xl border border-amber-300 bg-white" aria-labelledby="stranded-title">
            <div class="border-b border-amber-200 bg-amber-50 px-4 py-3">
                <h2 id="stranded-title" class="font-semibold text-amber-950">Paid, but without a sale</h2>
                <p class="text-sm text-amber-900">The order was called off, or the counter sale wasn’t finished. Send the money back.</p>
            </div>
            @error('payment')<p class="px-4 pt-3 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            <ul class="divide-y divide-line">
                @foreach ($stranded as $p)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <div class="min-w-0"><p class="font-semibold tabular-nums">{{ Money::format($p->refundable()) }}</p><p class="text-sm text-muted">{{ $p->label() }} · {{ $p->paid_at->format('d/m/Y H:i') }} · @if ($p->order)<a href="{{ route('sales.orders.show', $p->order) }}" class="underline">{{ $p->order->number }}</a>@else{{ $p::KINDS[$p->kind] }}@endif</p></div>
                        @if ($canCreate)
                            <form method="POST" action="{{ route('sales.payments.send-back', $p) }}" data-confirm-title="Send back {{ Money::format($p->refundable()) }}?" data-confirm-message="It goes to the card or account it came from. This can’t be undone." data-confirm-ok="Send back" data-loading-text="Sending…" data-error-title="Not sent back">
                                @csrf
                                <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas">Send back</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Payments">
        @if ($payments->isEmpty())
            <p class="px-6 py-12 text-center text-sm text-muted">No payments recorded yet.</p>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted"><tr>
                        <th class="px-4 py-2.5 font-semibold">Number</th><th class="px-4 py-2.5 font-semibold">Customer</th><th class="px-4 py-2.5 font-semibold">Date</th><th class="px-4 py-2.5 font-semibold">Method</th><th class="px-4 py-2.5 font-semibold">Reference</th><th class="px-4 py-2.5 text-right font-semibold">Amount</th><th class="px-4 py-2.5 text-right font-semibold">Kept as credit</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($payments as $p)
                            <tr>
                                <td class="px-4 py-2.5 font-mono font-semibold">{{ $p->number }}</td><td class="px-4 py-2.5">{{ $p->customer?->name ?? 'Walk-in' }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-muted">{{ $p->paid_on->format('d/m/Y') }}</td><td class="px-4 py-2.5 text-muted">{{ Payment::METHODS[$p->method] }}</td><td class="px-4 py-2.5 text-muted">{{ $p->reference }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ Money::format($p->amount) }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums text-muted">{{ $p->unallocated() > 0 ? Money::format($p->unallocated()) : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-card-list id="payment-cards" label="Payments" :paginator="$payments">
                @foreach ($payments as $p)
                    <x-mobile-card :title="$p->customer?->name ?? 'Walk-in'" :subtitle="$p->number" :meta="[$p->paid_on->format('d/m/Y'), Payment::METHODS[$p->method], $p->reference, $p->unallocated() > 0 ? Money::format($p->unallocated()).' kept as credit' : null]" :figure="Money::format($p->amount)" />
                @endforeach
            </x-card-list>
            @if ($payments->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $payments->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection
