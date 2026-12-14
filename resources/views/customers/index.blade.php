@extends('layouts.app')

@section('title', 'Customer & PIC')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Customer &amp; PIC</h1>
            <p class="text-muted">{{ $customers->total() }} customer di {{ $activeCompany->name }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('imports.create')
                <a href="{{ route('customers.import.create') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium hover:bg-canvas">Import Excel</a>
            @endcan
            @can('customers.create')
                <a href="{{ route('customers.create') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Customer baru</a>
            @endcan
        </div>
    </header>

    <x-section-tabs group="customers" active="customers.index" />

    @if ($pendingDuplicates > 0)
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-4" aria-label="Kemungkinan duplikat">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-amber-900">{{ $pendingDuplicates }} kemungkinan duplikat menunggu keputusan</h2>
                    <ul class="mt-1 text-sm text-amber-900">
                        @foreach ($duplicateSamples as $d)
                            <li>{{ $d->incoming['name'] ?? 'Baris import' }} <span class="text-amber-800">↔</span> {{ $d->customer?->name ?? 'customer terhapus' }}</li>
                        @endforeach
                        @if ($pendingDuplicates > $duplicateSamples->count())<li class="text-amber-800">dan {{ $pendingDuplicates - $duplicateSamples->count() }} lainnya</li>@endif
                    </ul>
                </div>
                @if ($duplicateSamples->first()?->import_batch_id)
                    <a href="{{ route('customers.import.show', $duplicateSamples->first()->import_batch_id) }}#duplikat" class="flex min-h-11 items-center rounded-lg border border-amber-400 bg-white px-4 text-sm font-medium text-amber-900">Tinjau</a>
                @endif
            </div>
        </section>
    @endif

    <form method="GET" class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
        <x-field name="q" label="Cari" :value="$filters['q'] ?? null" placeholder="Nama, kota, PIC, NPWP" class="lg:col-span-2" />
        <x-select name="status" label="Status" :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['status'] ?? null" placeholder="Semua" />
        <x-select name="tier" label="Tier" :options="collect($tiers)->mapWithKeys(fn ($t) => [$t->value => $t->value])->all()" :value="$filters['tier'] ?? null" placeholder="Semua" />
        <x-select name="branch_id" label="Cabang" :options="$branches->pluck('name', 'id')->all()" :value="$filters['branch_id'] ?? null" placeholder="Semua" />
        <div class="flex items-end gap-2">
            <button type="submit" class="min-h-11 flex-1 rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white hover:bg-brand-950">Terapkan</button>
            <a href="{{ route('customers.index') }}" class="flex min-h-11 items-center px-2 text-sm text-muted underline">Reset</a>
        </div>
    </form>

    <div class="overflow-x-auto rounded-xl border border-line bg-white">
        <table class="w-full min-w-[720px] text-sm">
            <thead>
                <tr class="border-b border-line text-left text-xs uppercase tracking-wide text-muted">
                    <th class="w-12 px-4 py-3 font-semibold">No.</th>
                    <th class="px-4 py-3 font-semibold">Customer</th>
                    <th class="px-4 py-3 font-semibold">Industri</th>
                    <th class="px-4 py-3 font-semibold">Tier</th>
                    <th class="px-4 py-3 font-semibold">Cabang · Owner</th>
                    <th class="px-4 py-3 font-semibold">PIC utama</th>
                    <th class="px-4 py-3 font-semibold">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($customers as $customer)
                    <tr class="border-b border-line/60 last:border-0 hover:bg-canvas/60">
                        <td class="px-4 py-3 tabular-nums text-muted">{{ $customers->firstItem() + $loop->index }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('customers.show', $customer) }}" class="font-semibold text-brand-700 hover:underline">{{ $customer->name }}</a>
                            <div class="text-xs text-muted">{{ $customer->entity_type->label() }}@if ($customer->city) · {{ $customer->city }}@endif</div>
                        </td>
                        <td class="px-4 py-3">{{ $customer->industry ?? '—' }}</td>
                        <td class="px-4 py-3 font-semibold">{{ $customer->tier?->value ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $customer->branch?->name ?? '—' }}<div class="text-xs text-muted">{{ $customer->owner?->name ?? 'Belum ditugaskan' }}</div></td>
                        <td class="px-4 py-3">
                            @if ($customer->primaryContact)
                                {{ $customer->primaryContact->name }}
                                <div class="font-mono text-xs text-muted">{{ $customer->primaryContact->phone_e164 ?? $customer->primaryContact->whatsapp_e164 ?? $customer->primaryContact->email }}</div>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3"><span class="rounded-md bg-canvas px-2 py-0.5 text-xs font-semibold">{{ $customer->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-muted">Belum ada customer yang cocok. @can('customers.create')<a class="font-medium text-brand-700 underline" href="{{ route('customers.create') }}">Tambah customer</a>@endcan</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $customers->links() }}
</div>
@endsection
