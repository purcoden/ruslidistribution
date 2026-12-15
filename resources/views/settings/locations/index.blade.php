@extends('layouts.app')

@section('title', 'Locations')

@section('content')
@php($types = \App\Modules\Inventory\Models\Location::TYPES)
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Settings</h1>
            <p class="text-muted">Locations are shared. Each one lists the companies that keep stock there.</p>
        </div>
        @if ($canUpdate)
            <a href="{{ route('settings.locations.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Add location
            </a>
        @endif
    </header>

    <x-section-tabs group="settings" active="settings.locations.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Locations">
        <x-card-list id="location-cards" label="Locations" everywhere>
            @foreach ($locations as $location)
                <x-mobile-card :href="route('settings.locations.edit', $location)" :title="$location->name" :subtitle="$location->code.' · '.($types[$location->type] ?? $location->type)"
                               :status="$location->active ? null : 'Closed'" tone="neutral"
                               :meta="[$location->companies->pluck('name')->join(', '), $location->bins_count ? $location->bins_count.' '.str('bin')->plural($location->bins_count) : 'No bins', $location->address]" />
            @endforeach
        </x-card-list>
    </section>
</div>
@endsection
