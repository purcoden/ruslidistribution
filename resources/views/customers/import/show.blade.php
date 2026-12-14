@extends('layouts.app')

@section('title', 'Hasil import')

@section('content')
@php($pending = $batch->candidates->filter->isPending())
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header>
        <a href="{{ route('customers.import.create') }}" class="text-sm text-muted underline">← Import</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Hasil import</h1>
        <p class="text-muted">{{ $batch->file_name }} · {{ $batch->created_at->translatedFormat('j F Y H.i') }}@if ($batch->user) · {{ $batch->user->name }}@endif</p>
    </header>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Ringkasan">
        @foreach ([['Baris', $batch->total], ['Masuk', $batch->imported], ['Duplikat', $batch->duplicates], ['Ditolak', $batch->rejected]] as [$label, $value])
            <div class="rounded-xl border border-line bg-white p-4"><div class="text-sm text-muted">{{ $label }}</div><div class="font-mono text-2xl font-semibold">{{ $value }}</div></div>
        @endforeach
    </section>

    @if ($batch->candidates->isNotEmpty())
        <section id="duplikat" class="rounded-xl border border-amber-300 bg-amber-50 p-5">
            <h2 class="font-semibold text-amber-900">Kemungkinan duplikat ({{ $pending->count() }} menunggu keputusan)</h2>
            <ul class="mt-3 flex flex-col gap-3">
                @foreach ($batch->candidates as $candidate)
                    <li class="rounded-lg bg-white p-4 text-sm">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <div class="text-xs font-semibold uppercase tracking-wide text-muted">Sudah ada</div>
                                <a class="font-semibold text-brand-700 hover:underline" href="{{ route('customers.show', $candidate->customer) }}">{{ $candidate->customer->name }}</a>
                                <div class="text-muted">{{ $candidate->customer->owner?->name ?? 'Belum ditugaskan' }}@if ($candidate->customer->primaryContact) · {{ $candidate->customer->primaryContact->name }}@endif</div>
                            </div>
                            <div>
                                <div class="text-xs font-semibold uppercase tracking-wide text-muted">Dari file</div>
                                <div class="font-semibold">{{ $candidate->incoming['name'] }}</div>
                                <div class="text-muted">{{ $candidate->incoming['contact']['name'] ?? '' }} {{ $candidate->incoming['contact']['phone'] ?? '' }}</div>
                            </div>
                        </div>
                        <p class="mt-2 text-amber-800">Cocok: {{ $candidate->matched_on }}</p>
                        @if ($candidate->isPending())
                            @if ($canResolve)
                                <form method="POST" action="{{ route('customers.duplicates.resolve', $candidate) }}" class="mt-3 flex flex-wrap gap-2">
                                    @csrf
                                    <button name="decision" value="merge" class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white">Gabungkan</button>
                                    <button name="decision" value="keep_both" class="min-h-11 rounded-lg border border-line px-4 font-medium">Bukan duplikat</button>
                                    <button name="decision" value="skip" class="min-h-11 rounded-lg border border-line px-4 font-medium text-muted">Lewati</button>
                                </form>
                            @else
                                <p class="mt-2 text-muted">Menunggu keputusan Manager atau Admin.</p>
                            @endif
                        @else
                            <p class="mt-2 font-medium text-brand-700">Keputusan: {{ ['merge' => 'digabungkan', 'keep_both' => 'dibuat sebagai customer baru', 'skip' => 'dilewati'][$candidate->decision] ?? $candidate->decision }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (! empty($batch->rejections))
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-2 font-semibold">Baris ditolak</h2>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[480px] text-sm">
                    <thead><tr class="border-b border-line text-left text-xs uppercase tracking-wide text-muted"><th class="w-12 py-2 pr-4">No.</th><th class="py-2 pr-4">Baris</th><th class="py-2 pr-4">Nama</th><th class="py-2">Alasan</th></tr></thead>
                    <tbody>
                        @foreach ($batch->rejections as $rejection)
                            <tr class="border-b border-line/60 last:border-0"><td class="py-2 pr-4 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-4 font-mono">{{ $rejection['row'] }}</td><td class="py-2 pr-4">{{ $rejection['name'] }}</td><td class="py-2 text-red-700">{{ $rejection['message'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <div class="flex gap-2">
        <a href="{{ route('customers.index') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 font-semibold text-white">Lihat customer</a>
        @if ($batch->create_leads)<a href="{{ route('leads.inbox') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 font-medium">Buka Inbox Lead</a>@endif
    </div>
</div>
@endsection
