<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="code" label="Code" required :value="$promo?->code" maxlength="30" placeholder="e.g. WINTER10" hint="Letters and numbers; customers type it in the cart." />
    <x-field name="percent" label="Discount (%)" type="number" min="0.01" max="50" step="0.01" inputmode="decimal" required :value="$promo ? (float) $promo->percent : null" />
</div>
<x-field name="description" label="Description" :value="$promo?->description" maxlength="120" placeholder="e.g. Winter pantry promo" hint="Shown to customers next to the discount." />
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="min_subtotal" label="Minimum order" type="number" min="0" step="0.01" inputmode="decimal" :value="$promo?->min_subtotal" placeholder="None" />
    <x-field name="max_uses" label="Maximum uses" type="number" min="1" step="1" inputmode="numeric" :value="$promo?->max_uses" placeholder="Unlimited" />
    <x-field name="valid_from" label="From" type="date" :value="$promo?->valid_from?->toDateString()" />
    <x-field name="valid_until" label="Until (last day)" type="date" :value="$promo?->valid_until?->toDateString()" />
</div>
