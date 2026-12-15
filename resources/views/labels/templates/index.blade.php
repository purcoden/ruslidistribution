@extends('layouts.app')

@section('title', 'Label templates')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header class="flex flex-col gap-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Label templates</h1>
                <p class="text-muted">Paper size and what goes on each label. For {{ $activeCompany->name }}.</p>
            </div>
            <a href="{{ route('labels.templates.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Add template
            </a>
        </div>
        <x-section-tabs group="labels" active="labels.templates.index" />
    </header>

    <section class="overflow-hidden rounded-xl border border-line bg-white">
        @if ($templates->isEmpty())
            <p class="px-5 py-12 text-center text-sm text-muted">No templates yet.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($templates as $t)
                    @php($shows = array_keys(array_filter(['price' => $t->show_price || in_array($t->kind, ['shelf', 'price_tag'], true), 'unit price' => $t->show_unit_price, 'batch & expiry' => $t->show_batch || $t->kind === 'carton'])))
                    <x-mobile-card :href="route('labels.templates.edit', $t)" :title="$t->name" :subtitle="$t->kindLabel().' · '.$t->sizeLabel()" class="lg:px-5"
                                   :status="$t->active ? null : 'Inactive'" :meta="$shows ? ['Shows '.implode(', ', $shows)] : []" />
                @endforeach
            </ul>
        @endif
    </section>

    <p class="text-sm text-muted">The A4 sizes are common sticker sheets. Check them against the box of the sheets you buy, then print once on plain paper with “Draw label outlines” and hold it against a sheet.</p>
</div>
@endsection
