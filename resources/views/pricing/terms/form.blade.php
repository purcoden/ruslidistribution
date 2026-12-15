@extends('layouts.app')

@php
    use App\Modules\Sales\Models\PaymentTerm;
    $editing = $term !== null;
@endphp
@section('title', $editing ? 'Edit '.$term->name : 'Add payment term')

@section('content')
<div class="mx-auto flex max-w-xl flex-col gap-5">
    <header>
        <a href="{{ route('settings.payment-terms.index') }}" class="text-sm text-muted underline">← Payment terms</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Edit '.$term->name : 'Add payment term' }}</h1>
    </header>

    <form method="POST" action="{{ $editing ? route('settings.payment-terms.update', $term) : route('settings.payment-terms.store') }}" class="grid gap-4 rounded-xl border border-line bg-white p-5"
          x-data="{ type: @js(old('type', $term?->type ?? 'days')), days: @js((string) old('days', $term?->days ?? 14)) }" data-no-confirm data-loading-text="Saving…" data-error-title="Check the details">
        @csrf
        @if ($editing) @method('PUT') @endif
        <x-field name="name" label="Name" required :value="$term?->name" maxlength="40" hint="Shown on orders and invoices, for example 14 days or 30 days EOM." />
        <x-select name="type" label="Due" :options="PaymentTerm::TYPES" :value="$term?->type ?? 'days'" x-model="type" />
        <div x-show="type !== 'prepaid'">
            <x-field name="days" label="Days" type="number" min="0" max="365" step="1" inputmode="numeric" x-model="days" ::disabled="type === 'prepaid'" />
        </div>
        <p class="rounded-lg bg-canvas px-3 py-2 text-sm" aria-live="polite" x-text="type === 'prepaid'
            ? 'The customer pays before the goods leave.'
            : (type === 'eom'
                ? `An invoice of 10 March is due ${days || 0} days after 31 March.`
                : (Number(days) === 0 ? 'Due on the invoice date.' : `An invoice of 10 March is due ${days} days later.`))"></p>

        <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
            <span>
                <span class="block text-sm font-medium">Default for new customers</span>
                <span class="block text-[13px] text-muted">{{ $editing && $term->is_default ? 'To change the default, open another term and make it the default.' : 'Replaces the current default.' }}</span>
            </span>
            <input type="hidden" name="is_default" value="0">
            <input type="checkbox" name="is_default" value="1" class="switch" @checked(old('is_default', $term?->is_default)) @disabled($editing && $term->is_default)>
        </label>
        @if ($editing)
            <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
                <span>
                    <span class="block text-sm font-medium">Active</span>
                    <span class="block text-[13px] text-muted">Inactive terms can’t be given to customers. Customers who have it keep it.</span>
                </span>
                <input type="hidden" name="active" value="0">
                <input type="checkbox" name="active" value="1" class="switch" @checked(old('active', $term->active))>
            </label>
        @endif
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Save' : 'Add term' }}</button></div>
    </form>
</div>
@endsection
