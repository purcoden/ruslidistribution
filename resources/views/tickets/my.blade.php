@extends('layouts.field')

@section('title', 'Tugas IT saya')
@section('back', route('dashboard'))

@section('content')
@php($dur = fn ($s) => \App\Modules\Tickets\Support\Duration::human($s))
<div class="flex flex-col gap-4" x-data x-init="setInterval(() => { if (navigator.onLine && document.visibilityState === 'visible' && $store.offline.pending === 0) window.location.reload(); }, 60000)">
    <p class="text-sm text-muted">{{ now()->translatedFormat('l, j F Y') }} · {{ $mine->count() }} tugas</p>

    @forelse ($mine as $ticket)
        <a href="{{ route('tickets.work', $ticket) }}" class="block rounded-2xl border border-line bg-white p-4 shadow-sm active:bg-canvas">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0"><div class="text-xs font-semibold text-brand-700">{{ $ticket->company->name }}</div><div class="font-mono text-xs text-muted">{{ $ticket->number }} · {{ $ticket->categoryLabel() }}</div><h2 class="font-semibold leading-snug">{{ $ticket->title }}</h2></div>
                <x-ticket-status :status="$ticket->status" />
            </div>
            @if ($ticket->onsite)
                <p class="mt-2 flex flex-wrap items-center gap-2 text-sm"><span class="rounded bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-900">Kunjungan cabang</span><span class="font-medium">{{ $ticket->visitBranch?->name }}</span>@if ($ticket->visit_at)<span class="text-muted">· {{ $ticket->visit_at->setTimezone(config('app.timezone'))->translatedFormat('j M H.i') }}</span>@endif @if ($ticket->arrived_at)<span class="text-xs font-semibold text-green-800">Sudah tiba</span>@endif</p>
            @endif
            <div class="mt-2 flex items-center justify-between text-xs text-muted"><span>{{ $ticket->requester->name }}@if (in_array($ticket->priority, ['high', 'urgent'])) · <span class="font-semibold text-red-700">{{ $ticket->priorityLabel() }}</span>@endif</span><span>{{ $ticket->started_at ? 'Kerja '.$dur($ticket->workSeconds()) : 'Belum dimulai' }}</span></div>
        </a>
    @empty
        <div class="rounded-2xl border border-dashed border-line p-10 text-center text-sm text-muted">Belum ada tugas IT untuk Anda.</div>
    @endforelse

    @if ($unassigned->isNotEmpty())
        <h2 class="mt-2 text-sm font-semibold text-muted">Tiket baru belum ditugaskan · {{ $unassigned->count() }}</h2>
        @foreach ($unassigned as $ticket)
            <a href="{{ route('tickets.work', $ticket) }}" class="block rounded-2xl border border-amber-300 bg-amber-50 p-4 active:bg-amber-100">
                <div class="text-xs font-semibold text-brand-700">{{ $ticket->company->name }}</div><div class="font-mono text-xs text-muted">{{ $ticket->number }} · {{ $ticket->categoryLabel() }}</div>
                <h3 class="font-semibold leading-snug">{{ $ticket->title }}</h3>
                <p class="mt-1 text-xs text-muted">{{ $ticket->requester->name }}@if ($ticket->onsite) · <span class="font-semibold text-blue-900">Kunjungan {{ $ticket->visitBranch?->name }}</span>@endif</p>
            </a>
        @endforeach
    @endif

    <a href="{{ route('tickets.index') }}" class="flex min-h-12 items-center justify-center rounded-xl border border-line bg-white font-medium">Semua tiket</a>
    <a href="{{ route('tickets.create') }}" class="flex min-h-12 items-center justify-center rounded-xl border border-line bg-white font-medium">+ Buat tiket</a>
</div>
@endsection
