@extends('layouts.app')

@php use App\Support\Money; @endphp
@section('title', 'Web store')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Settings</h1>
        <p class="text-muted">For {{ $company->name }}. Each company keeps its own settings.</p>
    </header>

    <x-section-tabs group="settings" active="settings.store" />

    @unless ($isStoreCompany)
        <p class="rounded-lg border border-line bg-white px-4 py-3 text-sm">This company has no online shop. The shops are <a href="{{ route('store.app') }}" class="font-semibold underline">/{{ config('store.path') }}</a> and <a href="{{ route('furniture.app') }}" class="font-semibold underline">/{{ config('store.furniture.path') }}</a>; these settings only apply to a company that runs one.</p>
    @endunless

    <section class="rounded-xl border border-line bg-white" aria-labelledby="delivery-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="delivery-title" class="font-semibold">Delivery and cashier</h2>
            <p class="text-sm text-muted">The delivery fee goes on the first invoice of a web order. Pick-up is free.</p>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.store.update') }}" class="grid gap-4 p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the details">
                @csrf @method('PUT')
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-field name="delivery_fee" label="Delivery fee" type="number" min="0" step="0.01" inputmode="decimal" :value="$company->delivery_fee" placeholder="Free" hint="Before GST. Empty: free." />
                    <x-field name="free_delivery_over" label="Free delivery from" type="number" min="0" step="0.01" inputmode="decimal" :value="$company->free_delivery_over" placeholder="Never" hint="Goods subtotal before GST." />
                    <x-field name="pos_max_discount" label="Cashier discount limit (%)" type="number" min="0" max="100" step="0.01" inputmode="decimal" required :value="(float) $company->pos_max_discount" hint="Above this needs order approval rights." />
                </div>
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save</button></div>
            </form>
        @else
            <dl class="grid gap-3 p-5 text-sm sm:grid-cols-3">
                <div><dt class="text-muted">Delivery fee</dt><dd class="font-medium">{{ $company->delivery_fee ? Money::format($company->delivery_fee) : 'Free' }}</dd></div>
                <div><dt class="text-muted">Free delivery from</dt><dd class="font-medium">{{ $company->free_delivery_over ? Money::format($company->free_delivery_over) : '—' }}</dd></div>
                <div><dt class="text-muted">Cashier discount limit</dt><dd class="font-medium">{{ (float) $company->pos_max_discount }}%</dd></div>
            </dl>
        @endif
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="promos-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="promos-title" class="font-semibold">Promo codes</h2>
            <p class="text-sm text-muted">A percentage off the goods of a web order. The code that ends soonest is shown on the store's home page with a countdown.</p>
        </div>
        @if ($promos->isEmpty())
            <p class="px-5 py-4 text-sm text-muted">No promo codes yet.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($promos as $promo)
                    @php
                        $expired = $promo->valid_until && $promo->valid_until->copy()->endOfDay()->isPast();
                        $usedUp = $promo->max_uses !== null && $promo->used_count >= $promo->max_uses;
                        $status = ! $promo->active ? 'Off' : ($expired ? 'Expired' : ($usedUp ? 'Used up' : 'Active'));
                        $meta = collect([
                            $promo->min_subtotal ? 'From '.Money::format($promo->min_subtotal) : null,
                            $promo->valid_until ? 'Until '.$promo->valid_until->format('j M Y') : null,
                            $promo->used_count.($promo->max_uses ? ' of '.$promo->max_uses : '').' used',
                        ])->filter()->values()->all();
                    @endphp
                    <x-mobile-card :href="$canUpdate ? route('settings.store.promos.edit', $promo) : null" :title="$promo->code" :subtitle="$promo->label()"
                                   :status="$status" :tone="$status === 'Active' ? 'success' : 'neutral'" :meta="$meta" />
                @endforeach
            </ul>
        @endif
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.store.promos.store') }}" class="grid gap-4 border-t border-line p-5" data-no-confirm data-loading-text="Adding…" data-error-title="Check the promo code">
                @csrf
                <h3 class="text-sm font-semibold">Add a promo code</h3>
                @include('settings.partials.promo-fields', ['promo' => null])
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Add promo code</button></div>
            </form>
        @endif
    </section>
</div>
@endsection
