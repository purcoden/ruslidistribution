@extends('layouts.app')

@php($editing = $transfer !== null)
@section('title', $editing ? 'Edit '.$transfer->number : 'New transfer')

@section('content')
<form method="POST" action="{{ $editing ? route('stock.transfers.update', $transfer) : route('stock.transfers.store') }}"
      x-data="stockLines({ lookupUrl: @js(route('stock.lookup')), mode: 'out', lines: @js($lines) })"
      class="mx-auto flex max-w-3xl flex-col gap-5 pb-24" data-no-confirm data-loading-text="Saving transfer…" data-error-title="Check the transfer">
    @csrf
    @if ($editing) @method('PUT') @endif
    <header>
        <a href="{{ $editing ? route('stock.transfers.show', $transfer) : route('stock.transfers.index') }}" class="text-sm text-muted underline">← {{ $editing ? $transfer->number : 'Transfers' }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Edit '.$transfer->number : 'New transfer' }}</h1>
        <p class="text-muted">For {{ $activeCompany->name }}. Stock leaves the origin when the transfer is sent.</p>
    </header>

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
        <x-select name="from_location_id" label="From" required :options="$locations" :value="$transfer?->from_location_id ?? array_key_first($locations)" data-location />
        <x-select name="to_location_id" label="To" required placeholder="Choose…" :options="$locations" :value="$transfer?->to_location_id" />
        <x-textarea name="note" label="Note" :value="$transfer?->note" rows="2" maxlength="1000" class="sm:col-span-2" />
    </section>

    @include('stock.partials.line-editor', ['mode' => 'out'])

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
        <div class="mx-auto flex max-w-3xl items-center justify-end gap-2">
            <button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Save draft</button>
            @can('stock.update')
                <button name="send_now" value="1" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save & send</button>
            @endcan
        </div>
    </div>
</form>
@endsection
