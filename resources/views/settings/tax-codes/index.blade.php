@extends('layouts.app')

@section('title', 'Tax codes')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Settings</h1>
        <p class="text-muted">For {{ $company->name }}. Each company keeps its own settings.</p>
    </header>

    <x-section-tabs group="settings" active="settings.tax-codes.index" />

    @unless ($company->gst_registered)
        <p class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            {{ $company->name }} isn't registered for GST, so tax codes are ignored on documents.
            <a href="{{ route('settings.company') }}" class="font-semibold underline">GST settings</a>
        </p>
    @endunless

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="tax-title">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <div>
                <h2 id="tax-title" class="font-semibold">Tax codes</h2>
                <p class="text-sm text-muted">Each product gets one. Check with your accountant which products are GST-free.</p>
            </div>
            @if ($canUpdate)
                <a href="{{ route('settings.tax-codes.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    Add tax code
                </a>
            @endif
        </div>

        @if ($taxCodes->isEmpty())
            <p class="px-5 py-12 text-center text-sm text-muted">No tax codes yet.</p>
        @else
            <table class="hidden w-full text-left text-sm lg:table">
                <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                    <tr>
                        <th class="px-5 py-2.5 font-semibold">Code</th>
                        <th class="px-5 py-2.5 font-semibold">Name</th>
                        <th class="px-5 py-2.5 text-right font-semibold">Rate</th>
                        <th class="px-5 py-2.5 font-semibold">Status</th>
                        <th class="px-5 py-2.5"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($taxCodes as $tax)
                        <tr class="hover:bg-canvas/40">
                            <td class="px-5 py-3 font-mono font-medium">{{ $tax->code }}</td>
                            <td class="px-5 py-3">{{ $tax->name }}</td>
                            <td class="px-5 py-3 text-right font-semibold tabular-nums">{{ $tax->rateLabel() }}</td>
                            <td class="px-5 py-3"><x-status :tone="$tax->active ? 'success' : 'neutral'">{{ $tax->active ? 'Active' : 'Inactive' }}</x-status></td>
                            <td class="px-5 py-3 text-right">
                                @if ($canUpdate)<a href="{{ route('settings.tax-codes.edit', $tax) }}" class="inline-flex h-9 items-center rounded-lg border border-line px-3 text-xs font-semibold hover:bg-canvas" aria-label="Edit {{ $tax->code }}">Edit</a>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <x-card-list id="tax-code-cards" label="Tax codes">
                @foreach ($taxCodes as $tax)
                    <x-mobile-card :href="$canUpdate ? route('settings.tax-codes.edit', $tax) : null" :title="$tax->name" :subtitle="'Code '.$tax->code"
                                   :status="$tax->active ? 'Active' : 'Inactive'" :tone="$tax->active ? 'success' : 'neutral'" :figure="$tax->rateLabel()" />
                @endforeach
            </x-card-list>
        @endif
    </section>
</div>
@endsection
