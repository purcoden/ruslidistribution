{{-- Item lines inside a form that uses x-data="stockLines(...)". $mode: out | signed --}}
@php($small = 'h-10 w-full rounded-lg border border-line bg-white px-2.5 text-[15px] focus:border-brand-600 focus:ring-0')
<section class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:p-5" aria-labelledby="lines-title" @scanned="onScan($event.detail)">
    <div class="flex items-baseline justify-between gap-3">
        <h2 id="lines-title" class="font-semibold">Items</h2>
        <span class="text-xs text-muted" x-text="`${lines.length} ${lines.length === 1 ? 'line' : 'lines'}`"></span>
    </div>

    <div class="relative">
        <div class="flex gap-2">
            <div class="relative flex-1">
                <label for="item-search" class="sr-only">Find an item</label>
                <input id="item-search" x-ref="search" type="search" x-model="query" @input="search()" @keydown.enter.prevent="searchNow()" autocomplete="off"
                       placeholder="Scan or type a name, SKU or barcode" class="h-11 w-full rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                <span x-show="searching" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-muted">Searching…</span>
            </div>
            <x-scan-button />
        </div>
        <ul x-show="results.length" x-cloak class="absolute inset-x-0 top-12 z-20 max-h-80 overflow-y-auto rounded-lg border border-line bg-white shadow-lg" role="listbox">
            <template x-for="item in results" :key="item.id">
                <li>
                    <button type="button" @click="add(item)" class="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left hover:bg-canvas">
                        <span class="min-w-0"><span class="block truncate text-sm font-medium" x-text="item.name"></span><span class="block font-mono text-xs text-muted" x-text="item.sku"></span></span>
                        <span x-show="item.on_hand !== null" class="shrink-0 text-xs text-muted" x-text="`${item.on_hand} ${item.unit}`"></span>
                    </button>
                </li>
            </template>
        </ul>
    </div>

    <p x-show="!lines.length" class="rounded-lg border border-dashed border-line px-4 py-8 text-center text-sm text-muted">No items yet. Scan a barcode or search above.</p>

    <ul class="grid gap-2">
        <template x-for="(line, index) in lines" :key="line.key">
            <li class="grid gap-2 rounded-lg border border-line p-3">
                <input type="hidden" :name="`lines[${index}][variant_id]`" :value="line.variant_id">
                <input type="hidden" :name="`lines[${index}][quantity]`" :value="signed(line)">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold" x-text="line.name"></p>
                        <p class="font-mono text-xs text-muted"><span x-text="line.sku"></span><span x-show="line.on_hand !== null && line.on_hand !== undefined" x-text="` · ${line.on_hand} on hand`"></span></p>
                    </div>
                    <button type="button" @click="remove(index)" class="-mr-1 -mt-1 flex size-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700" :aria-label="`Remove ${line.sku}`">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>
                <div class="flex flex-wrap items-end gap-2">
                    @if ($mode === 'signed')
                        <div class="flex h-10 overflow-hidden rounded-lg border border-line text-sm font-semibold" role="group" aria-label="Direction">
                            <button type="button" @click="line.direction = 'out'" class="px-3" :class="line.direction === 'out' ? 'bg-red-50 text-red-700' : 'text-muted'" :aria-pressed="line.direction === 'out'">− Remove</button>
                            <button type="button" @click="line.direction = 'in'" class="border-l border-line px-3" :class="line.direction === 'in' ? 'bg-emerald-50 text-emerald-700' : 'text-muted'" :aria-pressed="line.direction === 'in'">+ Add</button>
                        </div>
                    @endif
                    <label class="flex w-32 flex-col gap-1">
                        <span class="text-xs text-muted" x-text="`Qty (${line.unit || 'units'})`"></span>
                        <input type="number" x-model="line.quantity" min="0.001" step="0.001" inputmode="decimal" required class="{{ $small }}">
                    </label>
                    <template x-if="line.tracked && !needsNewBatch(line)">
                        <label class="flex min-w-48 flex-1 flex-col gap-1">
                            <span class="text-xs text-muted">Batch</span>
                            <select :name="`lines[${index}][batch_id]`" x-model="line.batch_id" class="{{ $small }}">
                                <option value="">First to expire (automatic)</option>
                                <template x-for="b in line.batches" :key="b.id"><option :value="b.id" x-text="b.quantity !== null ? `${b.label} — ${b.quantity}` : b.label"></option></template>
                            </select>
                        </label>
                    </template>
                    <template x-if="needsNewBatch(line)">
                        <div class="flex flex-1 gap-2">
                            <label class="flex w-40 flex-col gap-1">
                                <span class="text-xs text-muted">Expiry date</span>
                                <input type="date" :name="`lines[${index}][expiry_date]`" x-model="line.expiry_date" required class="{{ $small }}">
                            </label>
                            <label class="flex min-w-0 flex-1 flex-col gap-1">
                                <span class="text-xs text-muted">Batch no. (optional)</span>
                                <input type="text" :name="`lines[${index}][batch_number]`" x-model="line.batch_number" maxlength="40" class="{{ $small }}">
                            </label>
                        </div>
                    </template>
                </div>
            </li>
        </template>
    </ul>
</section>
