@extends('layouts.app')

@section('title', 'New adjustment')

@section('content')
<form method="POST" action="{{ route('stock.adjustments.store') }}"
      x-data="stockLines({ lookupUrl: @js(route('stock.lookup')), mode: 'signed', lines: [] })"
      class="mx-auto flex max-w-3xl flex-col gap-5 pb-24" data-no-confirm data-loading-text="Saving adjustment…" data-error-title="Check the adjustment">
    @csrf
    <header>
        <a href="{{ route('stock.adjustments.index') }}" class="text-sm text-muted underline">← Adjustments</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">New adjustment</h1>
        <p class="text-muted">
            For {{ $activeCompany->name }}. Stock is removed or added at average cost.
            @if ($limit > 0 && ! $canApprove)
                Adjustments worth more than {{ \App\Support\Money::format($limit) }} wait for approval.
            @endif
        </p>
    </header>

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2" x-data="{ reason: @js(old('reason', '')) }">
        <x-select name="location_id" label="Location" required :options="$locations" :value="array_key_first($locations)" data-location />
        <x-select name="reason" label="Reason" required placeholder="Choose…" :options="$reasons" x-model="reason" />
        <x-textarea name="note" label="Note" rows="2" maxlength="1000" class="sm:col-span-2" x-bind:required="['other', 'error'].includes(reason)"
                    hint="Required for “Other” and “Count error”." />
    </section>

    @include('stock.partials.line-editor', ['mode' => 'signed'])

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
        <div class="mx-auto flex max-w-3xl justify-end">
            <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $limit > 0 && ! $canApprove ? 'Submit adjustment' : 'Post adjustment' }}</button>
        </div>
    </div>
</form>
@endsection
