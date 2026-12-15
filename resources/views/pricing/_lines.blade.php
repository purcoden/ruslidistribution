{{--
    Item price editor (Alpine priceLines). Expects $lines, $dated (customer prices have an end date), $readonly.
    Posts prices[i][variant_id|unit_id|type|value|valid_until].
--}}
@php($small = 'h-10 w-full rounded-lg border border-line bg-white px-2.5 text-[15px] focus:border-brand-600 focus:ring-0 disabled:bg-canvas')
<section class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:p-5" aria-labelledby="prices-title"
         x-data="priceLines(@js(['itemsUrl' => route('pricing.items'), 'lines' => $lines, 'dated' => $dated, 'today' => today()->toDateString()]))" @scanned="scanned($event.detail)">
    <div class="flex items-baseline justify-between gap-3">
        <div>
            <h2 id="prices-title" class="font-semibold">{{ $title }}</h2>
            <p class="text-sm text-muted">{{ $intro }}</p>
        </div>
        <span class="shrink-0 text-xs text-muted" x-text="`${lines.length} ${lines.length === 1 ? 'item' : 'items'}`"></span>
    </div>

    @unless ($readonly)
        <div class="relative">
            <div class="flex gap-2">
                <div class="relative flex-1">
                    <label for="price-search" class="sr-only">Find an item</label>
                    <input id="price-search" type="search" x-model="query" @input="search()" @keydown.enter.prevent="searchNow()" autocomplete="off"
                           placeholder="Scan or type a name, SKU or barcode" class="h-11 w-full rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                    <span x-show="searching" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-muted">Searching…</span>
                </div>
                <x-scan-button />
            </div>
            <ul x-show="results.length" x-cloak class="absolute inset-x-0 top-12 z-20 max-h-80 overflow-y-auto rounded-lg border border-line bg-white shadow-lg" role="listbox">
                <template x-for="item in results" :key="item.variant_id">
                    <li>
                        <button type="button" @click="add(item)" class="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left hover:bg-canvas">
                            <span class="min-w-0"><span class="block truncate text-sm font-medium" x-text="item.name"></span><span class="font-mono text-xs text-muted" x-text="item.sku"></span></span>
                            <span class="shrink-0 text-sm tabular-nums text-muted" x-text="item.price.toLocaleString('en-AU', { style: 'currency', currency: 'AUD' })"></span>
                        </button>
                    </li>
                </template>
            </ul>
        </div>
    @endunless

    <p x-show="!lines.length" class="rounded-lg border border-dashed border-line px-4 py-8 text-center text-sm text-muted">{{ $empty }}</p>

    <ul class="grid gap-2" x-ref="list">
        <template x-for="(line, index) in lines" :key="line.key">
            <li class="grid gap-2 rounded-lg border border-line p-3">
                <input type="hidden" :name="`prices[${index}][variant_id]`" :value="line.variant_id">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold" x-text="line.name"></p>
                        <p class="font-mono text-xs text-muted" x-text="line.sku"></p>
                    </div>
                    @unless ($readonly)
                        <button type="button" @click="remove(line)" class="-mr-1 -mt-1 flex size-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700" :aria-label="`Remove ${line.sku}`">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    @endunless
                </div>
                <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-end">
                    <label class="flex flex-col gap-1 sm:w-40">
                        <span class="text-xs text-muted">Unit</span>
                        <select :name="`prices[${index}][unit_id]`" x-model="line.unit_id" class="{{ $small }}" @disabled($readonly)>
                            <option value="" x-text="`Each ${line.units.find((u) => u.factor === 1)?.name ?? 'unit'}`"></option>
                            <template x-for="u in line.units.filter((u) => u.factor > 1)" :key="u.id"><option :value="String(u.id)" x-text="`${u.name} (× ${u.factor})`" :selected="String(u.id) === line.unit_id"></option></template>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 sm:w-40">
                        <span class="text-xs text-muted">Price as</span>
                        <select :name="`prices[${index}][type]`" x-model="line.type" class="{{ $small }}" @disabled($readonly)>
                            @foreach (\App\Modules\Sales\Support\PriceRule::TYPES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 sm:w-32">
                        <span class="text-xs text-muted" x-text="line.type === 'discount' ? 'Discount (%)' : 'Price ($)'"></span>
                        <input type="number" data-value :name="`prices[${index}][value]`" x-model="line.value" min="0" :max="line.type === 'discount' ? 100 : null" step="0.01" inputmode="decimal" required class="{{ $small }}" @disabled($readonly)>
                    </label>
                    @if ($dated)
                        <label class="flex flex-col gap-1 sm:w-40">
                            <span class="text-xs text-muted">Until <span class="sr-only">(leave empty for no end date)</span></span>
                            <input type="date" :name="`prices[${index}][valid_until]`" x-model="line.valid_until" class="{{ $small }}" @disabled($readonly)>
                        </label>
                    @endif
                </div>
                <p class="text-xs text-muted"><span x-show="expired(line)" class="font-semibold text-amber-700">Ended, not used · </span><span x-text="preview(line)" aria-live="polite"></span></p>
            </li>
        </template>
    </ul>
</section>
