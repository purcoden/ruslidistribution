@extends('layouts.app')

@section('title', $level->name)

@section('content')
<form method="POST" action="{{ route('settings.price-levels.update', $level) }}" class="mx-auto flex max-w-3xl flex-col gap-5 pb-24" data-no-confirm data-loading-text="Saving…" data-error-title="Check the prices">
    @csrf @method('PUT')
    <header>
        <a href="{{ route('settings.price-levels.index') }}" class="text-sm text-muted underline">← Price levels</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $level->name }}</h1>
        <p class="text-muted">{{ $customers }} {{ Str::plural('customer', $customers) }} at {{ $activeCompany->name }} use this level.</p>
    </header>

    <fieldset class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2" @disabled(! $canUpdate)>
        <legend class="sr-only">Level</legend>
        <x-field name="name" label="Name" required :value="$level->name" maxlength="40" hint="For example Wholesale or Restaurants." />
        <x-field name="discount_percent" label="% off all base prices" type="number" min="0" max="100" step="0.01" inputmode="decimal"
                 :value="(float) $level->discount_percent ?: null" placeholder="0" hint="Used for items without their own price below." />
        <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5 sm:col-span-2">
            <span>
                <span class="block text-sm font-medium">Active</span>
                <span class="block text-[13px] text-muted">When off, customers on this level pay base prices.</span>
            </span>
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" class="switch" @checked(old('active', $level->active))>
        </label>
    </fieldset>

    @include('pricing._lines', [
        'title' => 'Item prices',
        'intro' => 'A price for one item in this level. “Each” prices are multiplied for cartons unless the carton has its own row.',
        'empty' => 'No item prices yet. Customers on this level get the % off above.',
        'dated' => false,
        'readonly' => ! $canUpdate,
    ])

    @if ($canUpdate)
        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
            <div class="mx-auto flex max-w-3xl justify-end">
                <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save level</button>
            </div>
        </div>
    @endif
</form>
@endsection
