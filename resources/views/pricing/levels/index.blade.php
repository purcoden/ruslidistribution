@extends('layouts.app')

@section('title', 'Price levels')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Settings</h1>
        <p class="text-muted">For {{ $activeCompany->name }}. Each company keeps its own settings.</p>
    </header>

    <x-section-tabs group="settings" active="settings.price-levels.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="levels-title">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <div>
                <h2 id="levels-title" class="font-semibold">Price levels</h2>
                <p class="text-sm text-muted">Give each customer a level. A level can take a % off all base prices and set its own price per item.</p>
            </div>
            @if ($canUpdate && $levels->count() < \App\Modules\Sales\Models\PriceLevel::MAX)
                <form method="POST" action="{{ route('settings.price-levels.store') }}" data-no-confirm data-quiet-success data-loading-text="Adding…">
                    @csrf
                    <button class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        Add level
                    </button>
                </form>
            @endif
        </div>

        <ul class="divide-y divide-line">
            @foreach ($levels as $level)
                @php($count = (int) ($customers[$level->id] ?? 0))
                <x-mobile-card :href="route('settings.price-levels.edit', $level)" :title="$level->name" :subtitle="$level->ruleLabel()"
                               :status="$level->active ? null : 'Inactive'" tone="neutral"
                               :meta="[$level->prices_count.' '.Str::plural('item price', $level->prices_count), $count.' '.Str::plural('customer', $count)]" />
            @endforeach
        </ul>
    </section>

    <p class="text-sm text-muted">Order of prices for a customer: their special price, then their level’s item price, then the level’s % off, then the base price. Set special prices on the customer’s page.</p>
</div>
@endsection
