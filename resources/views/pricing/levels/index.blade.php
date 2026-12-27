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

    @if ($tiers)
        @php($active = $levels->where('active', true))
        <section class="rounded-xl border border-line bg-white" aria-labelledby="tiers-title">
            <div class="border-b border-line px-5 py-4">
                <h2 id="tiers-title" class="font-semibold">Customer tiers</h2>
                <p class="text-sm text-muted">New customers start on a level and move up as they buy. They never move down by themselves.</p>
            </div>
            <form method="POST" action="{{ route('settings.price-levels.tiers') }}" class="flex flex-col gap-5 p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the tiers">
                @csrf @method('PUT')
                <fieldset class="flex flex-col gap-5" @disabled(! $canUpdate)>
                    <legend class="sr-only">Customer tiers</legend>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-select name="starting_level_id" label="New customers start on" :options="$active->pluck('name', 'id')" :value="$company->starting_level_id" placeholder="No level · base prices" />
                        <x-select name="level_up_by" label="They move up by" :options="\App\Modules\Sales\Support\Tiers::BY" :value="$company->level_up_by" />
                    </div>
                    <div>
                        <p class="text-sm font-medium">Move up at</p>
                        <p class="text-[13px] text-muted">Leave a level empty to only give it by hand. An order counts once its invoice is paid in full.</p>
                        <ul class="mt-2 divide-y divide-line border-y border-line">
                            @foreach ($active as $level)
                                <li class="flex items-center justify-between gap-4 py-2.5">
                                    <label for="reach-{{ $level->id }}" class="min-w-0">
                                        <span class="block truncate font-medium">{{ $level->name }}</span>
                                        <span class="block text-[13px] text-muted">{{ $level->ruleLabel() }}{{ $level->prices_count ? ' · '.$level->prices_count.' '.Str::plural('item price', $level->prices_count) : '' }}</span>
                                        @error("reach_at.{$level->id}")<span class="block text-sm text-red-600" role="alert">{{ $message }}</span>@enderror
                                    </label>
                                    <input id="reach-{{ $level->id }}" name="reach_at[{{ $level->id }}]" type="number" min="0" step="any" inputmode="decimal" placeholder="By hand"
                                           value="{{ old("reach_at.{$level->id}", $level->reach_at !== null ? (float) $level->reach_at : null) }}"
                                           class="h-11 w-32 shrink-0 rounded-lg border bg-white px-3 text-right text-base tabular-nums @error("reach_at.{$level->id}") border-red-500 @else border-line @enderror focus:border-brand-600 focus:ring-0">
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </fieldset>
                @if ($canUpdate)
                    <button class="min-h-11 self-end rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save tiers</button>
                @endif
            </form>
            @if ($waiting->isNotEmpty())
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-4">
                    <p class="min-w-0 flex-1 basis-64 text-sm">
                        <strong class="block">{{ $waiting->count() }} {{ Str::plural('customer', $waiting->count()) }} can move up now</strong>
                        <span class="text-muted">{{ $waiting->take(3)->map(fn ($w) => $w['profile']->customer->name.' to '.$w['level']->name)->join(', ') }}{{ $waiting->count() > 3 ? ' and '.($waiting->count() - 3).' more' : '' }}.</span>
                    </p>
                    <form method="POST" action="{{ route('settings.price-levels.move-up') }}" data-confirm-title="Move {{ $waiting->count() }} {{ Str::plural('customer', $waiting->count()) }} up?" data-confirm-message="Their new prices apply to their next orders.{{ \App\Support\Mail\EmailSettings::for($company)->on('tier') ? ' Customers who reached a higher level get an email.' : '' }}" data-confirm-ok="Move up" data-loading-text="Moving…">
                        @csrf
                        <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas">Move them up</button>
                    </form>
                </div>
            @endif
        </section>
    @endif

    <p class="text-sm text-muted">Order of prices for a customer: their special price, then their level’s item price, then the level’s % off, then the base price. Set special prices on the customer’s page.</p>
</div>
@endsection
