<!DOCTYPE html>
<html lang="en-AU">
<head>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.head', ['title' => 'POS'])
</head>
<body class="h-dvh overflow-hidden bg-canvas">
@php use App\Support\Money; @endphp
<div x-data="pos({ locations: @js($locations->pluck('id')->all()), urls: { items: @js(route('pos.items')), preview: @js(route('pos.preview')), store: @js(route('pos.store')), card: @js(route('pos.card.store')) } })"
     class="flex h-dvh flex-col pt-[env(safe-area-inset-top)]">

    <header class="flex items-center gap-3 border-b border-line bg-white px-3 py-2">
        <a href="{{ route('dashboard') }}" class="flex size-10 items-center justify-center rounded-lg text-ink hover:bg-canvas" aria-label="Back to the panel">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1 class="text-base font-bold">Point of sale</h1>
        <label class="ml-auto flex items-center gap-2 text-sm text-muted">Selling from
            <select x-model="locationId" class="min-h-10 rounded-lg border border-line bg-white px-2 text-sm font-medium text-ink">
                @foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
            </select>
        </label>
    </header>

    <main class="grid min-h-0 flex-1 lg:grid-cols-[1fr_380px]">
        <section class="flex min-h-0 flex-col">
            <div class="relative border-b border-line bg-white p-3">
                <div class="flex gap-2">
                    <input x-ref="query" x-model="query" @input="search()" @keydown.enter.prevent="enter()" type="text" inputmode="search" autocomplete="off" autofocus
                           placeholder="Scan a barcode or type name / SKU   (F2)" class="min-h-12 w-full rounded-lg border border-line px-3 text-base focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30">
                    <x-scan-button @scanned="scanned($event.detail)" />
                </div>
                <ul x-show="results.length" x-cloak class="absolute inset-x-3 top-full z-20 mt-1 max-h-80 overflow-y-auto rounded-lg border border-line bg-white shadow-lg">
                    <template x-for="r in results" :key="r.variant_id">
                        <li><button type="button" @click="add(r)" class="flex min-h-12 w-full items-center justify-between gap-3 px-3 py-2 text-left hover:bg-canvas">
                            <span><span class="block text-sm font-medium" x-text="r.name"></span><span class="text-xs text-muted" x-text="r.sku + ' · ' + r.available + ' here'"></span></span>
                            <span class="text-sm font-semibold" x-text="money(r.price)"></span>
                        </button></li>
                    </template>
                </ul>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto p-3">
                <p x-show="!lines.length" class="py-16 text-center text-muted">Scan an item to start a sale.</p>
                <ul class="flex flex-col gap-2">
                    <template x-for="l in lines" :key="l.key">
                        <li class="rounded-lg border border-line bg-white p-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0"><p class="truncate text-sm font-semibold" x-text="l.name"></p><p class="text-xs text-muted"><span x-text="l.sku"></span> · <span x-text="money(l.shown)"></span></p></div>
                                <p class="text-base font-bold" x-text="l.total === null ? '…' : money(l.total)"></p>
                            </div>
                            <div class="mt-2 flex items-center gap-2">
                                <div class="flex items-center rounded-lg border border-line">
                                    <button type="button" @click="bump(l, -1)" class="flex size-11 items-center justify-center text-lg" aria-label="One less">−</button>
                                    <input type="number" min="0" step="any" x-model.number="l.quantity" @change="l.quantity > 0 ? refresh() : remove(l)" class="h-11 w-16 border-x border-line text-center text-base" aria-label="Quantity">
                                    <button type="button" @click="bump(l, 1)" class="flex size-11 items-center justify-center text-lg" aria-label="One more">+</button>
                                </div>
                                <select x-model="l.unit_id" @change="refresh()" x-show="l.units.length > 1" class="min-h-11 rounded-lg border border-line bg-white px-2 text-sm" aria-label="Unit">
                                    <option value="">Each</option>
                                    <template x-for="u in l.units.filter(u => u.factor !== 1)" :key="u.id"><option :value="String(u.id)" x-text="u.name"></option></template>
                                </select>
                                <button type="button" @click="remove(l)" class="ml-auto flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-red-700 hover:bg-red-50">Remove</button>
                            </div>
                        </li>
                    </template>
                </ul>
            </div>
        </section>

        <aside class="flex flex-col border-t border-line bg-white lg:border-l lg:border-t-0">
            <dl class="grid grid-cols-2 gap-y-1 p-4 text-sm">
                <dt class="text-muted">Subtotal</dt><dd class="text-right" x-text="money(totals.subtotal)"></dd>
                <dt class="text-muted">GST</dt><dd class="text-right" x-text="money(totals.gst)"></dd>
                <dt class="pt-1 text-lg font-bold">Total</dt><dd class="pt-1 text-right text-2xl font-bold" x-text="money(totals.total)"></dd>
            </dl>
            <div class="mt-auto flex flex-col gap-2 p-4 pt-0 pb-[max(1rem,env(safe-area-inset-bottom))]">
                @if ($canSell)
                    <button type="button" :disabled="!lines.length" @click="openPay()" class="min-h-14 rounded-lg bg-brand-600 text-lg font-bold text-white hover:bg-brand-700 disabled:opacity-40">Pay  <span class="text-sm font-medium opacity-80">(F4)</span></button>
                    <button type="button" x-show="lines.length" @click="clear()" class="min-h-11 rounded-lg border border-line text-sm font-medium hover:bg-canvas">Clear basket</button>
                @else
                    <p class="rounded-lg bg-canvas p-3 text-sm text-muted">You can look at the screen but not complete sales.</p>
                @endif
                @if ($recent->isNotEmpty())
                    <details class="text-sm"><summary class="min-h-10 cursor-pointer py-2 text-muted">Recent sales</summary>
                        <ul class="divide-y divide-line">@foreach ($recent as $r)<li><a href="{{ route('pos.receipt', $r) }}" target="_blank" rel="noopener" class="flex min-h-11 items-center justify-between"><span class="font-mono">{{ $r->number }}</span><span>{{ Money::format($r->total) }}</span></a></li>@endforeach</ul>
                    </details>
                @endif
            </div>
        </aside>
    </main>

    {{-- Payment --}}
    <div x-show="paying" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center" role="dialog" aria-modal="true" aria-label="Take payment" @click.self="closePay()">
        <div class="w-full max-w-md rounded-t-2xl bg-white p-5 sm:rounded-2xl">
            <p class="text-sm text-muted">Amount due</p><p class="text-3xl font-bold" x-text="money(totals.total)"></p>
            <div x-show="!card" class="mt-4 grid grid-cols-3 gap-2">
                <template x-for="m in @js(array_values(array_filter([$counter['scan'] ? ['scan', 'Scan to pay'] : null, $counter['terminal'] ? ['terminal', 'Terminal'] : null, ['cash', 'Cash'], ['card', $counter['scan'] ? 'Other EFTPOS' : 'Card'], ['bank_transfer', 'Transfer']])))" :key="m[0]">
                    <button type="button" @click="method = m[0]" :aria-pressed="method === m[0]" :class="method === m[0] ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-line'" class="min-h-12 rounded-lg border px-1 text-sm font-semibold" x-text="m[1]"></button>
                </template>
            </div>
            {{-- A Square payment the customer is making right now --}}
            <div x-show="card" x-cloak class="mt-4 text-center" role="status">
                <template x-if="card?.qr"><img :src="card.qr" alt="QR code to pay by card" class="mx-auto size-64 max-w-full rounded-xl border border-line"></template>
                <p class="mt-3 font-semibold" x-text="card?.kind === 'scan' ? 'Ask the customer to scan with their phone camera' : 'Ask the customer to tap or insert their card'"></p>
                <p class="mt-1 text-sm text-muted"><span x-text="money(card?.amount)"></span> · waiting for the payment…</p>
                <p x-show="card?.test" class="mt-1 text-sm text-amber-800">Test mode: no real money is moved.</p>
                <button type="button" @click="cancelCard()" :disabled="busy" class="mt-4 min-h-12 w-full rounded-lg border border-line text-sm font-semibold hover:bg-canvas disabled:opacity-50">Cancel card payment</button>
            </div>
            <div x-show="!card" class="mt-3 flex gap-2">
                <input type="number" inputmode="decimal" step="0.01" min="0" x-model="given" @keydown.enter.prevent="square ? startCard() : (owing > 0 ? addTender() : complete())" class="min-h-12 w-full rounded-lg border border-line px-3 text-lg" aria-label="Amount received">
                <button type="button" x-show="!square" @click="addTender()" class="min-h-12 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas">Add</button>
            </div>
            <ul class="mt-3 text-sm"><template x-for="(t, i) in tenders" :key="i"><li class="flex justify-between py-1"><span x-text="t.label"></span><span x-text="money(t.amount)"></span></li></template></ul>
            <p x-show="owing > 0 && tenders.length" class="mt-1 text-sm text-muted">Still to pay <strong x-text="money(owing)"></strong></p>
            <p x-show="change > 0" class="mt-1 text-lg font-bold text-brand-700">Change <span x-text="money(change)"></span></p>
            <button type="button" x-show="square && !card && owing > 0" @click="startCard()" :disabled="busy" class="mt-4 min-h-14 w-full rounded-lg bg-brand-600 text-lg font-bold text-white hover:bg-brand-700 disabled:opacity-50" x-text="busy ? 'Starting…' : (method === 'scan' ? 'Show QR code' : 'Send to terminal')"></button>
            <button type="button" x-show="!card && !(square && owing > 0)" @click="complete()" :disabled="busy" class="mt-4 min-h-14 w-full rounded-lg bg-brand-600 text-lg font-bold text-white hover:bg-brand-700 disabled:opacity-50" x-text="busy ? 'Saving…' : 'Complete sale'"></button>
        </div>
    </div>

    {{-- Done --}}
    <div x-show="done" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="dialog" aria-modal="true">
        <div class="w-full max-w-sm rounded-2xl bg-white p-6 text-center">
            <p class="text-sm text-muted">Sale <span class="font-mono" x-text="done?.number"></span> complete</p>
            <p class="mt-1 text-3xl font-bold" x-text="money(done?.total)"></p>
            <p x-show="done?.change > 0" class="mt-2 text-xl font-bold text-brand-700">Change <span x-text="money(done?.change)"></span></p>
            <a :href="done?.receipt" target="_blank" rel="noopener" class="mt-4 flex min-h-12 items-center justify-center rounded-lg border border-line text-sm font-semibold hover:bg-canvas">Print receipt again</a>
            <button type="button" @click="next()" class="mt-2 min-h-14 w-full rounded-lg bg-brand-600 text-lg font-bold text-white hover:bg-brand-700">New sale</button>
        </div>
    </div>
</div>
<x-ios-alert />
</body>
</html>
