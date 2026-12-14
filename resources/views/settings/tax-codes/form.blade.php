@extends('layouts.app')

@php($editing = $taxCode !== null)
@section('title', $editing ? 'Edit tax code' : 'Add tax code')

@section('content')
<div class="mx-auto flex max-w-xl flex-col gap-5">
    <header>
        <a href="{{ route('settings.tax-codes.index') }}" class="text-sm text-muted underline">← Tax codes</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Edit '.$taxCode->code : 'Add tax code' }}</h1>
        <p class="text-muted">For {{ $company->name }}.</p>
    </header>

    <form method="POST" action="{{ $editing ? route('settings.tax-codes.update', $taxCode) : route('settings.tax-codes.store') }}" class="grid gap-4 rounded-xl border border-line bg-white p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the details">
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="grid grid-cols-[7.5rem_1fr] gap-4">
            <x-field name="code" label="Code" required :value="$taxCode?->code" maxlength="10" autocomplete="off" autocapitalize="characters" spellcheck="false" />
            <x-field name="name" label="Name" required :value="$taxCode?->name" maxlength="60" />
        </div>
        <x-field name="rate" label="Rate (%)" type="number" required :value="$editing ? rtrim($taxCode->rateLabel(), '%') : null" inputmode="decimal" min="0" max="100" step="0.01" hint="Use 0 for GST-free." />
        @if ($editing)
            <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
                <span>
                    <span class="block text-sm font-medium">Active</span>
                    <span class="block text-[13px] text-muted">Inactive codes can't be chosen for products.</span>
                </span>
                <input type="hidden" name="active" value="0">
                <input type="checkbox" name="active" value="1" class="switch" @checked($taxCode->active)>
            </label>
        @endif
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Save' : 'Add tax code' }}</button></div>
    </form>
</div>
@endsection
