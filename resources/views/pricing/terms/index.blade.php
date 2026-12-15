@extends('layouts.app')

@php use App\Modules\Organization\Models\Company; @endphp
@section('title', 'Payment terms')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Settings</h1>
        <p class="text-muted">For {{ $company->name }}. Each company keeps its own settings.</p>
    </header>

    <x-section-tabs group="settings" active="settings.payment-terms.index" />

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="terms-title">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <div>
                <h2 id="terms-title" class="font-semibold">Payment terms</h2>
                <p class="text-sm text-muted">When invoices are due. New customers get the default.</p>
            </div>
            @if ($canUpdate)
                <a href="{{ route('settings.payment-terms.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    Add term
                </a>
            @endif
        </div>
        <ul class="divide-y divide-line">
            @foreach ($terms as $term)
                @php($count = (int) ($customers[$term->id] ?? 0))
                <x-mobile-card :href="$canUpdate ? route('settings.payment-terms.edit', $term) : null" :title="$term->name" :subtitle="$term->description()"
                               :status="$term->is_default ? 'Default' : ($term->active ? null : 'Inactive')" :tone="$term->is_default ? 'info' : 'neutral'"
                               :meta="$count ? $count.' '.Str::plural('customer', $count) : null" />
            @endforeach
        </ul>
    </section>

    <section class="rounded-xl border border-line bg-white" aria-labelledby="credit-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="credit-title" class="font-semibold">Over the credit limit</h2>
            <p class="text-sm text-muted">What happens when an order takes a customer over their limit or they have overdue invoices. You can change it per customer.</p>
        </div>
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.payment-terms.policy') }}" class="grid gap-3 p-5" data-no-confirm data-loading-text="Saving…">
                @csrf @method('PUT')
                <fieldset class="grid gap-2">
                    <legend class="sr-only">Credit policy</legend>
                    @foreach ([
                        'warn' => 'Staff see a warning and can carry on.',
                        'approve' => 'The order waits until someone with approval rights okays it.',
                        'block' => 'The order can’t be confirmed until the customer pays.',
                    ] as $value => $help)
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line px-3 py-2.5 has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                            <input type="radio" name="credit_policy" value="{{ $value }}" class="mt-1 size-4 border-line text-brand-600" @checked(old('credit_policy', $company->credit_policy) === $value)>
                            <span><span class="block text-sm font-medium">{{ Company::CREDIT_POLICIES[$value] }}</span><span class="block text-[13px] text-muted">{{ $help }}</span></span>
                        </label>
                    @endforeach
                </fieldset>
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save</button></div>
            </form>
        @else
            <p class="px-5 py-4 text-sm">{{ Company::CREDIT_POLICIES[$company->credit_policy] ?? '—' }}</p>
        @endif
    </section>
</div>
@endsection
