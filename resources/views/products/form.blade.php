@extends('layouts.app')

@php
    $editing = $product !== null;
    $input = 'h-11 w-full rounded-lg border border-line bg-white px-3 text-base focus:border-brand-600 focus:ring-0';
    $small = 'h-10 w-full rounded-lg border border-line bg-white px-2.5 text-[15px] focus:border-brand-600 focus:ring-0';
    $title = $editing ? 'Edit '.$product->name : ($source ? 'Duplicate '.$source->name : 'Add product');
    $initial = $state + [
        'existingPhotos' => $editing ? $product->photos->map(fn ($p) => ['id' => $p->id, 'url' => $p->url()])->values() : [],
        'maxPhotos' => $maxPhotos,
    ];
@endphp

@section('title', $title)

@section('content')
<form method="POST" action="{{ $editing ? route('products.update', $product) : route('products.store') }}" enctype="multipart/form-data"
      x-data="productForm(@js($initial))" class="mx-auto flex max-w-3xl flex-col gap-5 pb-24"
      data-no-confirm data-loading-text="Saving product…" data-error-title="Check the product">
    @csrf
    @if ($editing) @method('PUT') @endif

    <header>
        <a href="{{ $editing ? route('products.show', $product) : route('products.index') }}" class="text-sm text-muted underline">← {{ $editing ? $product->name : 'Products' }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $title }}</h1>
        @if ($source && ! $editing)<p class="text-muted">Copied details and prices. SKUs and barcodes start empty.</p>@endif
    </header>

    {{-- Basics --}}
    <section class="grid gap-4 rounded-xl border border-line bg-white p-5" aria-labelledby="basics-title">
        <h2 id="basics-title" class="font-semibold">Details</h2>
        <x-field name="name" label="Name" required :value="$source?->name" maxlength="190" placeholder="e.g. Basmati rice 5 kg" />
        <x-textarea name="description" label="Description" :value="$source?->description" rows="3" maxlength="5000" hint="Shown in the online shop." />

        <fieldset>
            <legend class="mb-1.5 text-sm font-medium">Type</legend>
            <div class="grid grid-cols-2 gap-2">
                @foreach (\App\Modules\Catalog\Models\Product::TYPES as $value => $label)
                    <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2 text-sm" :class="type === '{{ $value }}' ? 'border-brand-600 bg-brand-50 font-semibold' : 'border-line'">
                        <input type="radio" name="type" value="{{ $value }}" x-model="type" class="text-brand-600 focus:ring-brand-600">
                        {{ $label }}
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-select name="category_id" label="Category" placeholder="No category" :options="$categories" :value="$source?->category_id" />
            <x-select name="brand_id" label="Brand" placeholder="No brand" :options="$brands" :value="$source?->brand_id" />
        </div>
        @if (auth()->user()->can('products.update') && (empty($categories) || empty($brands)))
            <p class="-mt-2 text-xs text-muted">Manage the lists in <a href="{{ route('categories.index') }}" class="underline">Categories</a> and <a href="{{ route('brands.index') }}" class="underline">Brands</a>.</p>
        @endif
        <x-select name="tax_code_id" label="Tax code" required :options="$taxCodes" :value="$defaultTaxCode" hint="Many basic foods are GST-free. Check with your accountant." />

        <label x-show="type === 'stock'" class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
            <span>
                <span class="block text-sm font-medium">Track batch & expiry date</span>
                <span class="block text-[13px] text-muted">Receiving asks for the expiry date; stock goes out first-expiry-first.</span>
            </span>
            <input type="hidden" name="track_expiry" value="0">
            <input type="checkbox" name="track_expiry" value="1" class="switch" x-model="trackExpiry">
        </label>
    </section>

    {{-- Online shop --}}
    <section x-show="type === 'stock'" class="grid gap-4 rounded-xl border border-line bg-white p-5" aria-labelledby="shop-title">
        <h2 id="shop-title" class="font-semibold">Online shop</h2>
        <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
            <span>
                <span class="block text-sm font-medium">Show in the online shop</span>
                <span class="block text-[13px] text-muted">Trade customers can see and order it in the web store.</span>
            </span>
            <input type="hidden" name="web_visible" value="0">
            <input type="checkbox" name="web_visible" value="1" class="switch" @checked(old('web_visible', $source?->web_visible ?? true))>
        </label>
        <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
            <span>
                <span class="block text-sm font-medium">Best seller</span>
                <span class="block text-[13px] text-muted">Listed first and featured on the shop's home page.</span>
            </span>
            <input type="hidden" name="featured" value="0">
            <input type="checkbox" name="featured" value="1" class="switch" @checked(old('featured', $source?->featured ?? false))>
        </label>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="origin" label="Origin" :value="$source?->origin" maxlength="80" placeholder="e.g. Bangka, Indonesia" />
            <x-field name="allergens" label="Allergens" :value="$source?->allergens" maxlength="160" placeholder="e.g. Contains fish, wheat" />
        </div>
        <x-textarea name="ingredients" label="Ingredients" :value="$source?->ingredients" rows="2" maxlength="2000" />
    </section>

    {{-- Photos --}}
    <section class="grid gap-3 rounded-xl border border-line bg-white p-5" aria-labelledby="photos-title">
        <div class="flex items-baseline justify-between gap-3">
            <h2 id="photos-title" class="font-semibold">Photos</h2>
            <span class="text-xs text-muted" x-text="`${photoCount} of ${maxPhotos}`"></span>
        </div>
        <ul class="grid grid-cols-3 gap-3 sm:grid-cols-5">
            <template x-for="photo in existingPhotos" :key="photo.id">
                <li class="relative">
                    <img :src="photo.url" alt="" class="aspect-square w-full rounded-lg border border-line object-cover" :class="removePhotos.includes(photo.id) && 'opacity-30'">
                    <template x-if="removePhotos.includes(photo.id)"><input type="hidden" name="remove_photos[]" :value="photo.id"></template>
                    <button type="button" @click="toggleRemove(photo.id)" class="absolute right-1 top-1 flex size-8 items-center justify-center rounded-full bg-white/95 shadow" :aria-label="removePhotos.includes(photo.id) ? 'Keep photo' : 'Remove photo'">
                        <svg x-show="!removePhotos.includes(photo.id)" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        <svg x-show="removePhotos.includes(photo.id)" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M3 12a9 9 0 109-9M3 4v5h5"/></svg>
                    </button>
                    <label x-show="!removePhotos.includes(photo.id)" class="mt-1 flex items-center gap-1.5 text-xs">
                        <input type="radio" name="main_photo" :value="photo.id" x-model.number="mainPhoto" class="text-brand-600 focus:ring-brand-600"> Main
                    </label>
                </li>
            </template>
            <template x-for="(photo, index) in newPhotos" :key="photo.key">
                <li class="relative">
                    <img :src="photo.url" alt="" class="aspect-square w-full rounded-lg border border-line object-cover">
                    <button type="button" @click="removeNewPhoto(index)" class="absolute right-1 top-1 flex size-8 items-center justify-center rounded-full bg-white/95 shadow" aria-label="Remove new photo">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                    <span class="mt-1 block text-xs text-muted">New</span>
                </li>
            </template>
            <li x-show="photoCount < maxPhotos">
                <label class="flex aspect-square w-full cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-line text-xs font-medium text-muted hover:bg-canvas">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8a2 2 0 012-2h2l2-2h6l2 2h2a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><circle cx="12" cy="13" r="3.5"/></svg>
                    Add photo
                    <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="addPhotos($event)">
                </label>
            </li>
        </ul>
        <input type="file" name="photos[]" multiple x-ref="photoFiles" class="hidden" tabindex="-1" aria-hidden="true">
        <p class="text-xs text-muted">On a phone you can take the photo with the camera. Large photos are resized before upload.</p>
    </section>

    {{-- Units --}}
    <section class="grid gap-3 rounded-xl border border-line bg-white p-5" aria-labelledby="units-title">
        <div>
            <h2 id="units-title" class="font-semibold">Units</h2>
            <p class="text-sm text-muted">Stock is counted in the first unit. Add bigger packs with how many base units they hold.</p>
        </div>
        <ul class="grid gap-2" x-ref="units">
            <template x-for="(unit, index) in units" :key="unit.key">
                <li class="grid grid-cols-[1fr_7.5rem_2.75rem] items-end gap-2">
                    <input type="hidden" :name="`units[${index}][key]`" :value="unit.key">
                    <template x-if="unit.id"><input type="hidden" :name="`units[${index}][id]`" :value="unit.id"></template>
                    <label class="flex flex-col gap-1">
                        <span class="text-xs text-muted" x-text="index === 0 ? 'Base unit' : 'Unit'"></span>
                        <input type="text" :name="`units[${index}][name]`" x-model="unit.name" maxlength="30" required placeholder="e.g. Carton" class="{{ $small }}">
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="text-xs text-muted" x-text="index === 0 ? 'Factor' : `× ${baseUnit.name || 'base'}`"></span>
                        <input type="number" :name="`units[${index}][factor]`" x-model="unit.factor" :readonly="index === 0" min="1" max="100000" step="1" inputmode="numeric" required class="{{ $small }} read-only:bg-canvas read-only:text-muted">
                    </label>
                    <button type="button" x-show="index > 0" @click="removeUnit(index)" class="flex size-10 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700" aria-label="Remove unit">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </li>
            </template>
        </ul>
        <div x-show="units.length < 6"><button type="button" @click="addUnit()" class="min-h-11 rounded-lg px-1 text-sm font-semibold text-brand-700">+ Add unit</button></div>
    </section>

    {{-- Variants & SKUs --}}
    <section class="grid gap-4 rounded-xl border border-line bg-white p-5" aria-labelledby="sku-title">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 id="sku-title" class="font-semibold" x-text="hasVariants ? 'Variants' : 'Price & SKU'"></h2>
                <p class="text-sm text-muted">Prices {{ $priceNote ?? 'as entered' }}, per base unit.</p>
            </div>
            <label class="flex shrink-0 items-center gap-2.5 text-sm font-medium">
                Has variants
                <input type="hidden" name="has_variants" :value="hasVariants ? 1 : 0">
                <input type="checkbox" class="switch" x-ref="variantSwitch" :checked="hasVariants" @change="setHasVariants($event.target.checked)" aria-describedby="variants-hint">
            </label>
        </div>
        <p id="variants-hint" class="sr-only">For sizes, colours or flavours, each with its own SKU and price.</p>

        <div x-show="hasVariants" class="grid gap-3 rounded-lg bg-canvas/60 p-3">
            <p class="text-[13px] text-muted">Options, e.g. Size: S, M, L. Each combination becomes a SKU.</p>
            <template x-for="(attribute, index) in attributes" :key="index">
                <div class="grid grid-cols-[8rem_1fr_2.75rem] items-end gap-2 max-sm:grid-cols-[1fr_2.75rem]">
                    <input type="hidden" :name="`attributes[${index}][name]`" :value="attribute.name.trim()">
                    <template x-for="value in attribute.values"><input type="hidden" :name="`attributes[${index}][values][]`" :value="value"></template>
                    <label class="flex flex-col gap-1">
                        <span class="text-xs text-muted">Option</span>
                        <input type="text" x-model="attribute.name" maxlength="30" placeholder="Size" class="{{ $small }}">
                    </label>
                    <label class="flex flex-col gap-1 max-sm:order-3 max-sm:col-span-2">
                        <span class="text-xs text-muted">Values, separated by commas</span>
                        <input type="text" x-model="attribute.text" @change="parseValues(attribute)" placeholder="S, M, L" class="{{ $small }}">
                    </label>
                    <button type="button" @click="removeAttribute(index)" class="flex size-10 items-center justify-center rounded-lg text-muted hover:bg-white hover:text-red-700" aria-label="Remove option">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>
            </template>
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="generate()" class="min-h-11 rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white">Create variants</button>
                <button type="button" x-show="attributes.length < 3" @click="addAttribute()" class="min-h-11 rounded-lg px-2 text-sm font-semibold text-brand-700">+ Add option</button>
            </div>
        </div>

        <ul class="grid gap-3">
            <template x-for="(variant, index) in variants" :key="variant.key">
                <li class="rounded-lg border border-line">
                    <template x-if="variant.id"><input type="hidden" :name="`variants[${index}][id]`" :value="variant.id"></template>
                    <template x-for="(value, name) in variant.options"><input type="hidden" :name="`variants[${index}][options][${name}]`" :value="value"></template>

                    <div x-show="hasVariants" class="flex items-center gap-2 border-b border-line px-3 py-2">
                        <button type="button" @click="open[variant.key] = !open[variant.key]" class="flex min-h-10 min-w-0 flex-1 items-center gap-2 text-left" :aria-expanded="!!open[variant.key]">
                            <svg class="size-4 shrink-0 text-muted transition-transform" :class="open[variant.key] && 'rotate-90'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M9 6l6 6-6 6"/></svg>
                            <span class="truncate font-semibold" x-text="optionLabel(variant)"></span>
                            <span class="truncate font-mono text-xs text-muted" x-text="variant.sku"></span>
                        </button>
                        <span class="shrink-0 text-sm font-semibold tabular-nums" x-show="!open[variant.key] && variant.price !== ''" x-text="`$${variant.price}`"></span>
                        <button type="button" x-show="variants.length > 1" @click="removeVariant(index)" class="flex size-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700" :aria-label="`Remove ${optionLabel(variant)}`">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </div>

                    <div x-show="!hasVariants || open[variant.key]" class="grid gap-3 p-3">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="flex flex-col gap-1">
                                <span class="text-sm font-medium">Price<span class="text-red-600" aria-hidden="true"> *</span></span>
                                <div class="relative">
                                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted">$</span>
                                    <input type="number" :name="`variants[${index}][price]`" x-model="variant.price" required min="0" step="0.01" inputmode="decimal" class="{{ $input }} pl-7">
                                </div>
                                <button type="button" x-show="hasVariants && variants.length > 1 && index === 0" @click="copyPriceToAll(variant)" class="self-start text-xs font-semibold text-brand-700">Use this price for all variants</button>
                            </label>
                            @if ($canSeeCosts)
                                <label class="flex flex-col gap-1">
                                    <span class="text-sm font-medium">Starting cost</span>
                                    <div class="relative">
                                        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted">$</span>
                                        <input type="number" :name="`variants[${index}][initial_cost]`" x-model="variant.initial_cost" min="0" step="0.0001" inputmode="decimal" class="{{ $input }} pl-7">
                                    </div>
                                    <span class="text-xs text-muted">Until the first purchase. Then average cost takes over.</span>
                                </label>
                            @endif
                        </div>

                        <label class="flex flex-col gap-1">
                            <span class="text-sm font-medium">SKU</span>
                            <input type="text" :name="`variants[${index}][sku]`" x-model="variant.sku" maxlength="64" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Leave blank to create one" class="{{ $input }} font-mono">
                        </label>

                        <fieldset class="grid gap-2">
                            <legend class="mb-1 text-sm font-medium">Barcodes</legend>
                            <template x-for="(unit, u) in units" :key="unit.key">
                                <label class="grid grid-cols-[5.5rem_1fr_auto] items-center gap-2" @scanned="variant.barcodes[unit.key] = $event.detail">
                                    <span class="truncate text-[13px] text-muted" x-text="unit.name || 'Unit'"></span>
                                    <input type="text" :name="`variants[${index}][barcodes][${unit.key}]`" x-model="variant.barcodes[unit.key]" maxlength="64" inputmode="numeric" autocomplete="off" spellcheck="false"
                                           :placeholder="u === 0 && type === 'stock' ? (variant.internal ? `Internal: ${variant.internal}` : 'Scan, or leave blank for an internal code') : 'Scan or type'"
                                           @keydown.enter.prevent="$event.target.closest('label').nextElementSibling?.querySelector('input')?.focus()"
                                           class="{{ $small }} font-mono">
                                    <x-scan-button label="Scan barcode" class="[&_button]:size-10" />
                                </label>
                            </template>
                        </fieldset>

                        <details class="group" x-show="type === 'stock'">
                            <summary class="flex min-h-10 cursor-pointer list-none items-center gap-1.5 text-sm font-semibold text-brand-700">
                                <svg class="size-4 transition-transform group-open:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M9 6l6 6-6 6"/></svg>
                                Content, weight & size
                            </summary>
                            <div class="mt-2 grid gap-3">
                                <div class="grid grid-cols-2 gap-2">
                                    <label class="flex flex-col gap-1">
                                        <span class="text-xs text-muted">Content (for unit price)</span>
                                        <input type="number" :name="`variants[${index}][content_quantity]`" x-model="variant.content_quantity" min="0" step="0.001" inputmode="decimal" placeholder="500" class="{{ $small }}">
                                    </label>
                                    <label class="flex flex-col gap-1">
                                        <span class="text-xs text-muted">Measure</span>
                                        <select :name="`variants[${index}][content_unit]`" x-model="variant.content_unit" class="{{ $small }}">
                                            <option value="">—</option>
                                            @foreach ($contentUnits as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                        </select>
                                    </label>
                                </div>
                                <div class="grid grid-cols-4 gap-2">
                                    @foreach (['weight_kg' => ['Weight kg', '0.001'], 'length_cm' => ['Length cm', '0.1'], 'width_cm' => ['Width cm', '0.1'], 'height_cm' => ['Height cm', '0.1']] as $field => [$label, $step])
                                        <label class="flex min-w-0 flex-col gap-1">
                                            <span class="truncate text-xs text-muted">{{ $label }}</span>
                                            <input type="number" :name="`variants[${index}][{{ $field }}]`" x-model="variant.{{ $field }}" min="0" step="{{ $step }}" inputmode="decimal" class="{{ $small }}">
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </details>
                    </div>
                </li>
            </template>
        </ul>
    </section>

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
        <div class="mx-auto flex max-w-3xl items-center justify-end gap-2">
            <a href="{{ $editing ? route('products.show', $product) : route('products.index') }}" class="flex min-h-11 items-center rounded-lg px-4 text-sm font-medium text-muted hover:bg-canvas">Cancel</a>
            <button class="min-h-11 rounded-lg bg-brand-600 px-6 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Save' : 'Add product' }}</button>
        </div>
    </div>
</form>
@endsection
