@extends('layouts.app')

@section('title', $promotion->exists ? 'Edit '.$promotion->name : 'Add promotion')

@section('content')
@php
    use App\Modules\Sales\Models\Promotion;
    $wholesale = $company->isWholesale();
    $chosen = fn (string $field, $saved) => array_map('intval', (array) old($field, $promotion->exists ? $saved->all() : []));
    $lists = [
        'products' => ['Products', $products, $chosen('products', $promotion->products->pluck('id'))],
        'categories' => ['Categories', $categories, $chosen('categories', $promotion->categories->pluck('id'))],
    ];
@endphp
<div class="mx-auto flex max-w-xl flex-col gap-5">
    <header>
        <a href="{{ route('settings.promotions') }}" class="text-sm text-muted underline">← Promotions</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $promotion->exists ? 'Edit '.$promotion->name : 'Add promotion' }}</h1>
        <p class="text-muted">For {{ $company->name }}.</p>
    </header>

    <form method="POST" action="{{ $promotion->exists ? route('settings.promotions.update', $promotion) : route('settings.promotions.store') }}" class="grid gap-5 rounded-xl border border-line bg-white p-5"
          x-data="{ kind: @js(old('kind', $promotion->kind)), scope: @js(old('scope', $promotion->scope)) }" data-no-confirm data-loading-text="Saving…" data-error-title="Check the promotion">
        @csrf @if ($promotion->exists) @method('PUT') @endif

        <x-select name="kind" label="Kind of promotion" required :options="Promotion::KINDS" :value="$promotion->kind" x-model="kind" />

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3" x-show="kind !== 'percent'">
            <x-field name="buy_quantity" label="Buy" type="number" min="1" step="1" inputmode="numeric" :value="$promotion->buy_quantity" x-bind:disabled="kind === 'percent'" />
            <div x-show="kind === 'buy_get'"><x-field name="get_quantity" label="Get" type="number" min="1" step="1" inputmode="numeric" :value="$promotion->get_quantity" x-bind:disabled="kind !== 'buy_get'" /></div>
            <div x-show="kind === 'bundle'" x-cloak><x-field name="bundle_price" label="For ($)" type="number" min="0.01" step="0.01" inputmode="decimal" :value="$promotion->bundle_price" :hint="$company->prices_include_gst ? 'GST included.' : 'Before GST.'" x-bind:disabled="kind !== 'bundle'" /></div>
        </div>
        <div class="max-w-[11rem]" x-show="kind !== 'bundle'"><x-field name="percent" label="Discount (%)" type="number" min="0.01" max="100" step="0.01" inputmode="decimal" :value="$promotion->percent !== null ? (float) $promotion->percent : null" x-bind:disabled="kind === 'bundle'" /></div>
        <p class="-mt-3 text-xs text-muted" x-show="kind === 'buy_get'">Off the ones they get. 100% makes them free. Customers put all of them in the cart, the free ones too.</p>

        <div x-show="kind !== 'percent'">
            <x-select name="same_product" label="Items that count together" required :options="[1 => 'The same product, any size or colour', 0 => 'Any mix of the products below']" :value="(int) $promotion->same_product"
                      hint="In a mix, the cheapest ones are free." x-bind:disabled="kind === 'percent'" />
        </div>
        @if ($wholesale)
            <x-select name="unit" label="Sold as" placeholder="Packs and cartons" :options="Promotion::UNITS" :value="$promotion->unit" hint="Packs and cartons are never counted together." />
        @endif

        <x-select name="scope" label="Applies to" required :options="Promotion::SCOPES" :value="$promotion->scope" x-model="scope" />
        @foreach ($lists as $field => [$label, $options, $ticked])
            <fieldset x-show="scope === '{{ $field }}'" x-data="{ find: '', count: {{ count($ticked) }} }" class="rounded-lg border border-line" @if ($field !== old('scope', $promotion->scope)) x-cloak @endif>
                <legend class="sr-only">{{ $label }}</legend>
                <div class="flex items-center gap-3 border-b border-line p-2">
                    <input type="search" x-model="find" aria-label="Find in {{ strtolower($label) }}" placeholder="Find {{ strtolower($label) }}" class="h-11 min-w-0 flex-1 rounded-lg border-0 bg-canvas px-3 text-base focus:ring-2 focus:ring-brand-600" @keydown.enter.prevent>
                    <span class="shrink-0 pr-2 text-sm text-muted" x-text="`${count} chosen`" aria-live="polite"></span>
                </div>
                <div class="max-h-72 overflow-y-auto p-1">
                    @forelse (collect($options)->sortBy(fn ($name, $id) => in_array((int) $id, $ticked, true) ? 0 : 1) as $id => $name)
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg px-2 text-sm hover:bg-canvas" x-show="@js(mb_strtolower($name)).includes(find.trim().toLowerCase())">
                            <input type="checkbox" name="{{ $field }}[]" value="{{ $id }}" @checked(in_array((int) $id, $ticked, true)) :disabled="scope !== '{{ $field }}'" @change="count += $event.target.checked ? 1 : -1" class="size-5 rounded border-line text-brand-600">
                            <span>{{ $name }}</span>
                        </label>
                    @empty
                        <p class="p-3 text-sm text-muted">There are none yet.</p>
                    @endforelse
                </div>
            </fieldset>
            @error($field)<p class="-mt-3 text-sm text-red-600" role="alert" x-show="scope === '{{ $field }}'">{{ $message }}</p>@enderror
        @endforeach

        <x-field name="name" label="Name" required :value="$promotion->name" maxlength="120" placeholder="e.g. Buy 1 get 1 on crackers" hint="The heading on the shop's promo page." />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="starts_on" label="From" type="date" :value="$promotion->starts_on?->toDateString()" hint="Empty: straight away." />
            <x-field name="ends_on" label="Until (last day)" type="date" :value="$promotion->ends_on?->toDateString()" hint="Empty: until you turn it off." />
        </div>
        <div class="max-w-[14rem]" x-show="kind !== 'percent'"><x-field name="max_times" label="Most times per order" type="number" min="1" step="1" inputmode="numeric" :value="$promotion->max_times" placeholder="No limit" x-bind:disabled="kind === 'percent'" /></div>

        <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
            <span><span class="block text-sm font-medium">Active</span><span class="block text-[13px] text-muted">Turn off to stop it before its last day.</span></span>
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" class="switch" @checked(old('active', $promotion->active))>
        </label>
        <p class="text-xs text-muted">An item gets one promotion, the one that saves most, and no promo code on top. Promotions may go below cost: check your margin first.</p>
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save promotion</button></div>
    </form>

    @if ($promotion->exists)
        <form method="POST" action="{{ route('settings.promotions.destroy', $promotion) }}" data-confirm-title="Delete {{ $promotion->name }}?" data-confirm-message="Orders that already have it keep their price." data-confirm-ok="Delete" data-danger data-loading-text="Deleting…">
            @csrf @method('DELETE')
            <button class="min-h-11 px-1 text-sm font-semibold text-red-700 underline">Delete promotion</button>
        </form>
    @endif
</div>
@endsection
