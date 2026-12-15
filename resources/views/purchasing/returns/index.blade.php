@extends('layouts.app')

@section('title', 'Supplier returns')

@section('content')
@php
    use App\Support\Money;
    $multi = $companies->count() > 1;
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Supplier returns</h1>
            <p class="text-muted">Stock sent back to suppliers. It leaves at average cost.</p>
        </div>
        @if ($canCreate)
            <a href="{{ route('purchasing.returns.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                New return
            </a>
        @endif
    </header>

    <x-section-tabs group="purchasing" active="purchasing.returns.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Supplier returns">
        @include('stock.partials.document-filters', ['clearUrl' => route('purchasing.returns.index'), 'placeholder' => 'Number or supplier'])
        @if ($returns->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <p class="font-semibold">{{ collect($filters)->filter()->isNotEmpty() ? 'No returns match your search' : 'No returns yet' }}</p>
                <p class="text-sm text-muted">Return damaged, faulty or wrong items to the supplier here.</p>
            </div>
        @else
            <x-card-list id="return-cards" label="Supplier returns" :paginator="$returns" everywhere>
                @foreach ($returns as $r)
                    <x-mobile-card :href="route('purchasing.returns.show', $r)" :title="$r->supplier->name" :subtitle="$r->number.' · '.$r->reasonLabel()"
                                   :meta="[$multi ? $r->company->name : null, $r->location->name, $r->lines_count.' '.str('line')->plural($r->lines_count), $r->created_at->format('j M Y')]"
                                   :figure="$canSeeCosts($r->company_id) ? Money::format($r->total_value) : null" />
                @endforeach
            </x-card-list>
            @if ($returns->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $returns->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection
