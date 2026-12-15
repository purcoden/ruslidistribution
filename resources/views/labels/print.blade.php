@extends('layouts.app')

@section('title', 'Print labels')

@php
    $small = 'h-10 w-full rounded-lg border border-line bg-white px-2.5 text-[15px] focus:border-brand-600 focus:ring-0';
    $templateJson = $templates->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'kind' => $t->kind, 'per_page' => $t->perPage(), 'paper' => $t->paper, 'size' => $t->sizeLabel()])->values();
@endphp

@section('content')
<form method="POST" action="{{ route('labels.pdf') }}" target="_blank" @submit="submit($event)"
      x-data="labelPrint({ itemsUrl: @js(route('labels.items')), templates: @js($templateJson), templateId: @js($templateId), lines: @js($lines), locations: @js($locations), locationId: @js($locationId) })"
      class="mx-auto flex max-w-3xl flex-col gap-5 pb-24">
    @csrf
    <header class="flex flex-col gap-4">
        <div>
            @if ($receipt)
                <a href="{{ route('purchasing.receipts.show', $receipt) }}" class="text-sm text-muted underline">← {{ $receipt->number }}</a>
            @endif
            <h1 class="mt-1 text-2xl font-bold tracking-tight">Print labels</h1>
            <p class="text-muted">Makes a PDF for an A4 sticker sheet or a label printer. Print it at 100% (actual size), not “fit to page”.</p>
        </div>
        <x-section-tabs group="labels" active="labels.print" />
    </header>

    @error('lines')<p class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>@enderror

    @if ($templates->isEmpty())
        <p class="rounded-xl border border-dashed border-line bg-white px-4 py-10 text-center text-muted">No label templates yet.@if ($canManage) <a href="{{ route('labels.templates.create') }}" class="font-semibold text-brand-700 underline">Add one</a>.@endif</p>
    @else
        <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-[1fr_auto]">
            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium">Template</span>
                <select name="template_id" x-model="templateId" class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                    @foreach ($templates->groupBy('kind') as $kind => $group)
                        <optgroup label="{{ \App\Modules\Labels\Models\LabelTemplate::KINDS[$kind] ?? $kind }}">
                            @foreach ($group as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
                <span class="text-xs text-muted" x-text="template?.size"></span>
            </label>
            <label class="flex flex-col gap-1.5 sm:w-40" x-show="template?.paper === 'sheet'">
                <span class="text-sm font-medium">Start at label</span>
                <input type="number" name="start" x-model="start" min="1" :max="template?.per_page" inputmode="numeric" class="h-11 rounded-lg border border-line px-3 focus:border-brand-600 focus:ring-0">
                <span class="text-xs text-muted">To reuse a part-used sheet.</span>
            </label>
        </section>

        {{-- Bins --}}
        <section x-show="isBin" x-cloak class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:p-5">
            <div class="flex items-end justify-between gap-3">
                <label class="flex flex-1 flex-col gap-1.5">
                    <span class="text-sm font-medium">Location</span>
                    <select x-model="locationId" class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                        <template x-for="l in locations" :key="l.id"><option :value="l.id" x-text="l.name"></option></template>
                    </select>
                </label>
                <button type="button" x-show="locationBins.length" @click="bins = bins.length === locationBins.length ? [] : locationBins.map((b) => b.id)" class="min-h-11 rounded-lg border border-line px-3 text-sm font-medium" x-text="bins.length === locationBins.length ? 'Clear' : 'All'"></button>
            </div>
            <p x-show="!locationBins.length" class="rounded-lg border border-dashed border-line px-4 py-6 text-center text-sm text-muted">This location has no bins. Add them in Settings → Locations.</p>
            <ul class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <template x-for="bin in locationBins" :key="bin.id">
                    <li>
                        <label class="flex min-h-11 items-center gap-2 rounded-lg border border-line px-3 font-mono text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                            <input type="checkbox" name="bins[]" :value="bin.id" x-model.number="bins" :disabled="!isBin" class="size-4 rounded border-line text-brand-600">
                            <span x-text="bin.code"></span>
                        </label>
                    </li>
                </template>
            </ul>
        </section>

        {{-- Items --}}
        <section x-show="!isBin" class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:p-5" @scanned="onScan($event.detail)">
            <div class="flex items-baseline justify-between gap-3">
                <h2 class="font-semibold">Items</h2>
                <span class="text-xs text-muted" x-text="`${lines.length} ${lines.length === 1 ? 'item' : 'items'}`"></span>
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
                    <template x-for="item in results" :key="item.variant_id">
                        <li>
                            <button type="button" @click="add(item)" class="flex w-full flex-col px-3 py-2.5 text-left hover:bg-canvas">
                                <span class="truncate text-sm font-medium" x-text="item.name"></span><span class="font-mono text-xs text-muted" x-text="item.sku"></span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>

            <p x-show="!lines.length" class="rounded-lg border border-dashed border-line px-4 py-8 text-center text-sm text-muted">No items yet. Scan a barcode or search above.</p>

            <ul class="grid gap-2">
                <template x-for="(line, index) in lines" :key="line.key">
                    <li class="grid gap-2 rounded-lg border border-line p-3">
                        <input type="hidden" :name="`lines[${index}][variant_id]`" :value="line.variant_id" :disabled="isBin">
                        <input type="hidden" :name="`lines[${index}][reprint_id]`" :value="line.reprint_id ?? ''" :disabled="isBin">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold" x-text="line.name"></p>
                                <p class="font-mono text-xs text-muted" x-text="line.sku"></p>
                            </div>
                            <button type="button" @click="remove(index)" class="-mr-1 -mt-1 flex size-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700" :aria-label="`Remove ${line.sku}`">
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        </div>
                        <div class="flex flex-wrap items-end gap-2">
                            <label class="flex w-24 flex-col gap-1">
                                <span class="text-xs text-muted">Labels</span>
                                <input type="number" :name="`lines[${index}][copies]`" x-model="line.copies" min="0" max="2000" inputmode="numeric" required :disabled="isBin" class="{{ $small }}">
                            </label>
                            <label class="flex w-36 flex-col gap-1" x-show="line.units.length > 1">
                                <span class="text-xs text-muted">Unit</span>
                                <select :name="`lines[${index}][unit_id]`" x-model="line.unit_id" :disabled="isBin" class="{{ $small }}">
                                    <template x-for="u in line.units" :key="u.id"><option :value="u.id" x-text="u.factor > 1 ? `${u.name} (× ${u.factor})` : u.name"></option></template>
                                </select>
                            </label>
                            <label class="flex min-w-44 flex-1 flex-col gap-1" x-show="line.tracked && line.batches.length">
                                <span class="text-xs text-muted">Batch</span>
                                <select :name="`lines[${index}][batch_id]`" x-model="line.batch_id" :disabled="isBin" class="{{ $small }}">
                                    <option value="">No batch on label</option>
                                    <template x-for="b in line.batches" :key="b.id"><option :value="b.id" x-text="b.label"></option></template>
                                </select>
                            </label>
                        </div>
                    </li>
                </template>
            </ul>
        </section>

        <label class="flex items-center gap-3 text-sm">
            <input type="checkbox" name="outline" value="1" class="size-5 rounded border-line text-brand-600">
            <span>Draw label outlines <span class="text-muted">(test on plain paper first)</span></span>
        </label>

        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
            <div class="mx-auto flex max-w-3xl items-center justify-between gap-3">
                <p class="text-sm text-muted"><span class="font-semibold text-ink" x-text="total"></span> labels<span x-show="template?.paper === 'sheet'" x-text="` · ${sheets} ${sheets === 1 ? 'sheet' : 'sheets'}`"></span></p>
                <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Make PDF</button>
            </div>
        </div>
    @endif
</form>
@endsection
