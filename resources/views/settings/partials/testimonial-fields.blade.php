<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="name" label="Customer name" required :value="$testimonial?->name" maxlength="80" placeholder="e.g. Sarah M." hint="Ask the customer how they'd like to be named." />
    <x-field name="location" label="Suburb or city" :value="$testimonial?->location" maxlength="80" placeholder="e.g. Hornsby NSW" />
</div>
<x-textarea name="quote" label="What they said" required :value="$testimonial?->quote" rows="3" maxlength="600" hint="Their own words, with their permission. Up to 600 characters." />
<div class="grid gap-4 sm:grid-cols-3">
    <x-select name="rating" label="Rating" :options="[5 => '5 stars', 4 => '4 stars', 3 => '3 stars', 2 => '2 stars', 1 => '1 star']" :value="$testimonial?->rating" placeholder="No rating" />
    <x-select name="product_id" label="Product bought" :options="$products" :value="$testimonial?->product_id" placeholder="None" />
    <x-field name="sort" label="Order" type="number" min="0" max="999" step="1" inputmode="numeric" :value="$testimonial?->sort" placeholder="0" hint="Lower shows first." />
</div>
<label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
    <span>
        <span class="block text-sm font-medium">Show on the shop</span>
        <span class="block text-[13px] text-muted">Only publish real customers' words.</span>
    </span>
    <input type="hidden" name="published" value="0">
    <input type="checkbox" name="published" value="1" class="switch" @checked(old('published', $testimonial?->published ?? false))>
</label>
