@extends('layouts.field')

@section('title', 'Tugas saya')
@section('back', route('dashboard'))

@section('content')
<div class="flex flex-col gap-4" x-data x-init="setInterval(() => { if (navigator.onLine && document.visibilityState === 'visible' && $store.offline.pending === 0) window.location.reload(); }, 60000)">
    <p class="text-sm text-muted">{{ now()->translatedFormat('l, j F Y') }} · {{ $tasks->count() }} tugas</p>

    @forelse ($tasks as $task)
        @php($open = $task->stops->whereIn('status', ['pending', 'arrived'])->first())
        <a href="{{ route('messenger.work', $task->id) }}" class="block rounded-2xl border border-line bg-white p-4 shadow-sm active:bg-canvas">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0"><div class="text-xs font-semibold text-brand-700">{{ $task->company->name }}</div><h2 class="font-semibold leading-snug">{{ $task->title }}</h2></div>
                <x-messenger-status :status="$task->status" />
            </div>
            <p class="mt-1 text-sm text-muted">{{ $task->kindLabel() }}@if ($task->priority === 'urgent') · <span class="font-semibold text-red-700">Mendesak</span>@endif</p>
            @if ($open)<p class="mt-2 text-sm">Berikutnya: <span class="font-medium">{{ $open->name }}</span>@if ($task->stops->count() > 1) <span class="text-muted">({{ $task->stops->whereIn('status', ['done', 'failed'])->count() }}/{{ $task->stops->count() }})</span>@endif</p>
            @elseif ($task->status !== 'completed')<p class="mt-2 text-sm font-medium text-brand-700">Semua tujuan selesai. Kembali ke kantor.</p>@endif
            <div class="mt-2 flex items-center justify-between text-xs"><span class="text-muted">{{ $task->due_at ? 'Tenggat '.$task->due_at->translatedFormat('j M H.i') : 'Tanpa tenggat' }}</span>@if ($task->isLate())<span class="font-semibold text-red-700">Terlambat</span>@endif</div>
        </a>
    @empty
        <div class="rounded-2xl border border-dashed border-line p-10 text-center text-sm text-muted">Belum ada tugas untuk Anda hari ini.</div>
    @endforelse

    @can('messenger.create')<a href="{{ route('messenger.index') }}" class="flex min-h-12 items-center justify-center rounded-xl border border-line bg-white font-medium">Semua tugas</a>@endcan
</div>
@endsection
