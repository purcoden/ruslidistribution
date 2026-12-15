@extends('layouts.app')

@section('title', $adjustment->number)

@section('content')
@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
@endphp
<div class="mx-auto flex max-w-4xl flex-col gap-5 {{ $canApprove ? 'pb-24' : '' }}">
    <header>
        <a href="{{ route('stock.adjustments.index') }}" class="text-sm text-muted underline">← Adjustments</a>
        <h1 class="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $adjustment->number }}</span> <x-status :tone="$adjustment->statusTone()">{{ $adjustment->statusLabel() }}</x-status></h1>
        <p class="text-muted">{{ $adjustment->reasonLabel() }} · {{ $adjustment->location->name }} · {{ $adjustment->company->name }}</p>
    </header>

    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-3">
        <div><dt class="text-muted">Created</dt><dd class="font-medium">{{ $adjustment->created_at->format('j M Y, g:i a') }} · {{ $adjustment->creator?->name }}</dd></div>
        <div><dt class="text-muted">{{ $adjustment->status === 'rejected' ? 'Rejected' : 'Approved / posted' }}</dt><dd class="font-medium">{{ $adjustment->decided_at ? $adjustment->decided_at->format('j M Y, g:i a').' · '.$adjustment->decider?->name : '—' }}</dd></div>
        @if ($canSeeCosts)<div><dt class="text-muted">Value at cost</dt><dd class="font-medium tabular-nums">{{ Money::format($adjustment->total_value) }}</dd></div>@endif
        @if ($adjustment->stock_count_id)<div><dt class="text-muted">From stock count</dt><dd><a href="{{ route('stock.counts.show', $adjustment->stock_count_id) }}" class="font-medium underline">View count</a></dd></div>@endif
        @if ($adjustment->note)<div class="sm:col-span-3"><dt class="text-muted">Note</dt><dd class="whitespace-pre-line">{{ $adjustment->note }}</dd></div>@endif
        @if ($adjustment->decision_note)<div class="sm:col-span-3"><dt class="text-muted">Decision note</dt><dd class="whitespace-pre-line">{{ $adjustment->decision_note }}</dd></div>@endif
    </dl>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="lines-title">
        <h2 id="lines-title" class="border-b border-line px-4 py-3 font-semibold">Items <span class="text-sm font-normal text-muted">· {{ $adjustment->lines->count() }}</span></h2>
        <ul class="divide-y divide-line">
            @foreach ($adjustment->lines as $line)
                @php($qty = (float) $line->quantity)
                <li class="flex items-center justify-between gap-4 px-4 py-3">
                    <div class="min-w-0">
                        <p class="truncate font-semibold">{{ $line->variant->product->name }}@if ($line->variant->options) · {{ implode(' / ', $line->variant->options) }}@endif</p>
                        <p class="text-[13px] text-muted"><span class="font-mono">{{ $line->variant->sku }}</span>@if ($line->batch) · {{ $line->batch->label() }}@endif</p>
                    </div>
                    <div class="shrink-0 text-right">
                        <p @class(['font-semibold tabular-nums', 'text-red-700' => $qty < 0, 'text-emerald-700' => $qty > 0])>{{ $qty > 0 ? '+' : '' }}{{ StockLedger::qty($qty) }} <span class="text-xs font-normal text-muted">{{ $line->variant->product->units->first()?->name }}</span></p>
                        @if ($canSeeCosts && $line->value !== null)<p class="text-xs text-muted tabular-nums">{{ Money::format($line->value) }}</p>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    @if ($canApprove)
        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
            <div class="mx-auto flex max-w-4xl flex-wrap items-center justify-end gap-2" x-data="{ rejecting: false }">
                <form x-show="rejecting" x-cloak method="POST" action="{{ route('stock.adjustments.reject', $adjustment) }}" class="flex w-full gap-2 sm:w-auto sm:flex-1"
                      data-confirm-title="Reject {{ $adjustment->number }}?" data-confirm-message="Stock stays as it is. {{ $adjustment->creator?->name ?? 'The creator' }} is notified." data-confirm-ok="Reject" data-danger>
                    @csrf
                    <label for="decision_note" class="sr-only">Reason for rejecting</label>
                    <input id="decision_note" name="decision_note" maxlength="255" placeholder="Reason (optional)" class="h-11 min-w-0 flex-1 rounded-lg border border-line px-3 focus:border-brand-600 focus:ring-0">
                    <button class="min-h-11 rounded-lg bg-red-600 px-4 text-sm font-semibold text-white hover:bg-red-700">Reject</button>
                </form>
                <button type="button" x-show="!rejecting" @click="rejecting = true; $nextTick(() => document.getElementById('decision_note').focus())" class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold text-red-700 hover:bg-red-50">Reject…</button>
                <form method="POST" action="{{ route('stock.adjustments.approve', $adjustment) }}" data-confirm-title="Approve {{ $adjustment->number }}?" data-confirm-message="Stock at {{ $adjustment->location->name }} is updated now." data-confirm-ok="Approve">
                    @csrf
                    <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Approve & post</button>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
