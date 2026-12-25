{{-- Number search and status filter of a stock document list. --}}
@php
    $statusOptions = collect($statuses ?? [])->map(fn ($s) => $s[0])->all();
    $chips = array_filter([
        'status' => $filters['status'] ? ($statusOptions[$filters['status']] ?? null) : null,
    ]);
@endphp
<x-filter-sheet :clear-url="$clearUrl" :chips="$chips" :searching="filled($filters['q'] ?? null)"
                class="border-b border-line p-3 {{ isset($statuses) ? 'lg:grid-cols-[1fr_11rem_auto]' : 'lg:grid-cols-[1fr_auto]' }}">
    <x-slot:search>
        <label for="q" class="mb-1.5 block text-sm font-medium max-lg:sr-only">Search</label>
        <div class="relative">
            <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="{{ $placeholder ?? 'Document number' }}" autocomplete="off" class="h-11 w-full rounded-lg border border-line bg-white pl-9 pr-3 focus:border-brand-600 focus:ring-0">
        </div>
    </x-slot:search>
    @isset($statuses)
        <x-select name="status" label="Status" placeholder="Any status" :options="$statusOptions" :value="$filters['status']" />
    @endisset
</x-filter-sheet>
