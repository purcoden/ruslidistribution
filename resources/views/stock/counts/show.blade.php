@extends('layouts.app')

@section('title', $count->number)

@section('content')
@php
    use App\Modules\Inventory\Http\Controllers\CountController;
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
    $field = 'h-11 w-full rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0';
    $name = fn ($v) => $v->product->name.($v->options ? ' · '.implode(' / ', $v->options) : '');
    $bar = ($canCount) || ($count->status === 'submitted' && $canApprove);
@endphp
<div class="mx-auto flex max-w-4xl flex-col gap-5 {{ $bar ? 'pb-24' : '' }}">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('stock.counts.index') }}" class="text-sm text-muted underline">← Stock counts</a>
            <h1 class="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight"><span class="font-mono">{{ $count->number }}</span> <x-status :tone="$count->statusTone()">{{ $count->statusLabel() }}</x-status>@if ($count->opening)<x-status tone="info">Opening stock</x-status>@endif</h1>
            <p class="text-muted">{{ $count->location->name }} · {{ $count->category?->name ?? 'All items' }} · {{ $count->company->name }}</p>
        </div>
        @if (in_array($count->status, ['counting', 'submitted'], true) && ($canCount || $canApprove))
            <form method="POST" action="{{ route('stock.counts.cancel', $count) }}" data-confirm-title="Cancel {{ $count->number }}?" data-confirm-message="Counted quantities are kept on record but stock isn't changed." data-confirm-ok="Cancel count" data-danger>
                @csrf
                <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold text-red-700 hover:bg-red-50">Cancel count</button>
            </form>
        @endif
    </header>

    @if ($count->status === 'approved' && $count->adjustment)
        <p class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">
            Approved {{ $count->decided_at?->format('j M Y') }} by {{ $count->decider?->name }}. Stock was updated by
            <a href="{{ route('stock.adjustments.show', $count->adjustment) }}" class="font-semibold underline">{{ $count->adjustment->number }}</a>.
        </p>
    @elseif ($count->status === 'submitted' && ! $canApprove)
        <p class="rounded-lg border border-line bg-white px-4 py-3 text-sm text-muted" role="status">Submitted {{ $count->submitted_at?->format('j M Y, g:i a') }}. Waiting for approval.</p>
    @endif

    @if ($canCount)
        <div x-data="stockCount({ lookupUrl: @js(route('stock.lookup')), saveUrl: @js(route('stock.counts.lines.store', $count)), locationId: {{ $count->location_id }}, companyId: {{ $count->company_id }}, lines: @js($lines->map(fn ($l) => CountController::lineJson($l))->values()) })"
             class="flex flex-col gap-5" @scanned="onScan($event.detail)">
            <section class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:p-5" aria-labelledby="count-title">
                <h2 id="count-title" class="font-semibold">Count an item</h2>
                <div class="relative">
                    <div class="flex gap-2">
                        <label for="count-search" class="sr-only">Find an item</label>
                        <input id="count-search" x-ref="search" type="search" x-model="query" @keydown.enter.prevent="find()" autocomplete="off" autofocus
                               placeholder="Scan or type a SKU, barcode or name" class="{{ $field }} flex-1">
                        <x-scan-button />
                    </div>
                    <ul x-show="results.length" x-cloak class="absolute inset-x-0 top-12 z-20 max-h-80 overflow-y-auto rounded-lg border border-line bg-white shadow-lg" role="listbox">
                        <template x-for="item in results" :key="item.id">
                            <li><button type="button" @click="pick(item)" class="block w-full px-3 py-2.5 text-left hover:bg-canvas"><span class="block truncate text-sm font-medium" x-text="item.name"></span><span class="block font-mono text-xs text-muted" x-text="item.sku"></span></button></li>
                        </template>
                    </ul>
                </div>

                <template x-if="current">
                    <form @submit.prevent="save('add')" class="grid gap-3 rounded-lg border border-brand-200 bg-brand-50/40 p-3" data-no-confirm>
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0"><p class="truncate font-semibold" x-text="current.name"></p><p class="font-mono text-xs text-muted" x-text="current.sku"></p></div>
                            <button type="button" @click="current = null" class="text-sm text-muted underline">Clear</button>
                        </div>
                        <div class="flex flex-wrap items-end gap-2">
                            <label class="flex w-36 flex-col gap-1">
                                <span class="text-xs text-muted" x-text="`Quantity (${current.unit || 'units'})`"></span>
                                <input x-ref="quantity" type="number" x-model="quantity" step="0.001" inputmode="decimal" required class="{{ $field }} text-lg font-semibold tabular-nums">
                            </label>
                            <template x-if="current.tracked">
                                <div class="flex flex-1 flex-wrap gap-2">
                                    <label class="flex min-w-44 flex-1 flex-col gap-1" x-show="current.batches.length">
                                        <span class="text-xs text-muted">Batch</span>
                                        <select x-model="batchId" class="{{ $field }}">
                                            <option value="">New batch…</option>
                                            <template x-for="b in current.batches" :key="b.id"><option :value="b.id" x-text="b.label"></option></template>
                                        </select>
                                    </label>
                                    <label class="flex w-40 flex-col gap-1" x-show="!batchId">
                                        <span class="text-xs text-muted">Expiry date</span>
                                        <input type="date" x-model="expiryDate" class="{{ $field }}">
                                    </label>
                                    <label class="flex w-36 flex-col gap-1" x-show="!batchId">
                                        <span class="text-xs text-muted">Batch no. (optional)</span>
                                        <input type="text" x-model="batchNumber" maxlength="40" class="{{ $field }}">
                                    </label>
                                </div>
                            </template>
                        </div>
                        <div class="flex gap-2">
                            <button class="min-h-11 flex-1 rounded-lg bg-brand-600 px-4 font-semibold text-white disabled:opacity-60 sm:flex-none" :disabled="saving">Add to count</button>
                            <button type="button" @click="save('set')" :disabled="saving" class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold">Replace total</button>
                        </div>
                        <p class="text-xs text-muted">“Add” adds to an earlier count of this item. “Replace total” overwrites it.</p>
                    </form>
                </template>
            </section>

            <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="counted-title">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                    <h2 id="counted-title" class="font-semibold">Counted <span class="text-sm font-normal text-muted" x-text="`· ${lines.length}`"></span></h2>
                    <input type="search" x-model="filter" placeholder="Filter" aria-label="Filter counted items" class="h-9 w-40 rounded-lg border border-line px-3 text-sm focus:border-brand-600 focus:ring-0">
                </div>
                <p x-show="!lines.length" class="px-4 py-10 text-center text-sm text-muted">Nothing counted yet.</p>
                <ul class="divide-y divide-line">
                    <template x-for="line in shown" :key="line.id">
                        <li class="flex items-center justify-between gap-3 px-4 py-2.5">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold" x-text="line.name"></p>
                                <p class="text-xs text-muted"><span class="font-mono" x-text="line.sku"></span><span x-show="line.batch" x-text="` · ${line.batch}`"></span><span x-text="` · ${line.by ?? ''} ${line.at ?? ''}`"></span></p>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                <span class="font-semibold tabular-nums" x-text="line.counted"></span> <span class="text-xs text-muted" x-text="line.unit"></span>
                                <button type="button" @click="remove(line)" class="ml-1 flex size-9 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700" :aria-label="`Remove ${line.sku}`">
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                                </button>
                            </div>
                        </li>
                    </template>
                </ul>
            </section>
        </div>
    @else
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="counted-title">
            <h2 id="counted-title" class="border-b border-line px-4 py-3 font-semibold">Counted <span class="text-sm font-normal text-muted">· {{ $lines->count() }}</span></h2>
            @if ($lines->isEmpty())
                <p class="px-4 py-10 text-center text-sm text-muted">Nothing was counted.</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($lines as $line)
                        @php($diff = $line->difference())
                        <li class="flex items-start justify-between gap-4 px-4 py-3">
                            <div class="min-w-0">
                                <p class="font-semibold">{{ $name($line->variant) }}</p>
                                <p class="text-xs text-muted"><span class="font-mono">{{ $line->variant->sku }}</span>@if ($line->batch) · {{ $line->batch->label() }}@endif · {{ $line->counter?->name }}</p>
                            </div>
                            <dl class="shrink-0 text-right text-sm">
                                <div><dt class="sr-only">Counted</dt><dd class="font-semibold tabular-nums">{{ StockLedger::qty($line->counted_quantity) }} <span class="text-xs font-normal text-muted">{{ $line->variant->product->units->first()?->name }}</span></dd></div>
                                @if ($showSystem)
                                    <div class="text-xs text-muted"><dt class="inline">System</dt> <dd class="inline tabular-nums">{{ StockLedger::qty($line->system_quantity) }}</dd></div>
                                    <div><dt class="sr-only">Difference</dt><dd @class(['text-xs font-semibold tabular-nums', 'text-red-700' => $diff < 0, 'text-emerald-700' => $diff > 0, 'text-muted' => $diff == 0])>{{ $diff > 0 ? '+' : '' }}{{ StockLedger::qty($diff) }}@if ($canSeeCosts && $diff != 0) · {{ Money::format($diff * ($count->opening ? (float) ($line->variant->initial_cost ?? 0) : StockLedger::costOf($line->variant))) }}@endif</dd></div>
                                @endif
                            </dl>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($missing->isNotEmpty())
            <section class="overflow-hidden rounded-xl border border-amber-200 bg-white" aria-labelledby="missing-title">
                <div class="border-b border-amber-200 bg-amber-50 px-4 py-3">
                    <h2 id="missing-title" class="font-semibold text-amber-900">Not counted · {{ $missing->count() }}</h2>
                    <p class="text-[13px] text-amber-900/80">These have stock at {{ $count->location->name }} but weren't counted. Approval leaves them unchanged. Reopen the count to add them.</p>
                </div>
                <ul class="divide-y divide-line text-sm">
                    @foreach ($missing as $level)
                        <li class="flex items-center justify-between gap-3 px-4 py-2.5">
                            <span class="min-w-0 truncate">{{ $name($level->variant) }} <span class="font-mono text-xs text-muted">{{ $level->variant->sku }}</span></span>
                            @if ($showSystem)<span class="shrink-0 tabular-nums text-muted">{{ StockLedger::qty($level->quantity) }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endif

    @if ($bar)
        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
            <div class="mx-auto flex max-w-4xl justify-end gap-2">
                @if ($canCount)
                    <form method="POST" action="{{ route('stock.counts.submit', $count) }}" data-confirm-title="Submit {{ $count->number }}?" data-confirm-message="Counting stops and the count goes to an approver." data-confirm-ok="Submit">
                        @csrf
                        <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Finish & submit</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('stock.counts.reopen', $count) }}" data-confirm-title="Reopen {{ $count->number }}?" data-confirm-message="Counters can add or correct items again." data-confirm-ok="Reopen">
                        @csrf
                        <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Reopen</button>
                    </form>
                    <form method="POST" action="{{ route('stock.counts.approve', $count) }}" data-confirm-title="Approve {{ $count->number }}?" data-confirm-message="Stock at {{ $count->location->name }} is set to the counted quantities. Items not counted stay as they are." data-confirm-ok="Approve">
                        @csrf
                        <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Approve</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
