@extends('layouts.app')

@section('title', 'Messenger')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="text-2xl font-bold tracking-tight">Messenger</h1><p class="text-muted">Pengantaran dokumen dan urusan luar kantor</p></div>
        <div class="flex flex-wrap gap-2">
            @if ($canReport)<a href="{{ route('messenger.report') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Laporan</a>@endif
            @can('messenger.update')<a href="{{ route('messenger.my') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Tugas saya</a>@endcan
            @if ($canCreate)<a href="{{ route('messenger.create') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Permintaan baru</a>@endif
        </div>
    </header>

    <nav class="flex flex-wrap gap-2" aria-label="Status tugas">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('messenger.index', array_filter(['tab' => $key] + $filters)) }}" @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $tab === $key, 'border-line bg-white' => $tab !== $key])>{{ $label }} · {{ $counts[$key] }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('messenger.index') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4" aria-label="Filter">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-select name="assignee" label="Messenger" placeholder="Semua messenger" :options="$messengers->pluck('name', 'id')->all()" :value="$filters['assignee']" />
        <x-select name="kind" label="Jenis" placeholder="Semua jenis" :options="$kinds" :value="$filters['kind']" />
        <button class="min-h-11 rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white">Terapkan</button>
        @if ($filters['assignee'] || $filters['kind'])<a href="{{ route('messenger.index', ['tab' => $tab]) }}" class="flex min-h-11 items-center px-2 text-sm text-muted underline">Reset</a>@endif
    </form>

    <div class="overflow-x-auto rounded-xl border border-line bg-white">
        <table class="w-full min-w-[760px] text-left text-sm">
            <thead class="border-b border-line text-xs uppercase tracking-wide text-muted">
                <tr><th class="w-12 p-3">No.</th><th class="p-3">Tugas</th><th class="p-3">Tujuan</th><th class="p-3">Messenger</th><th class="p-3">Tenggat</th><th class="p-3">Status</th></tr>
            </thead>
            <tbody>
                @forelse ($tasks as $task)
                    <tr class="border-b border-line align-top last:border-0">
                        <td class="p-3 tabular-nums text-muted">{{ $tasks->firstItem() + $loop->index }}</td>
                        <td class="p-3"><a href="{{ route('messenger.show', $task) }}" class="font-semibold text-brand-700 hover:underline">{{ $task->title }}</a>
                            <div class="font-mono text-xs text-muted">{{ $task->number }} · {{ $task->kindLabel() }}@if ($task->priority === 'urgent') · <span class="font-semibold text-red-700">Mendesak</span>@endif</div></td>
                        <td class="p-3">{{ $task->stops->first()?->name }}@if ($task->stops->count() > 1)<span class="text-xs text-muted"> +{{ $task->stops->count() - 1 }} tujuan</span>@endif
                            <div class="text-xs text-muted">{{ $task->stops->where('status', 'done')->count() }} / {{ $task->stops->count() }} selesai</div></td>
                        <td class="p-3">{{ $task->assignee?->name ?? '—' }}<div class="text-xs text-muted">diminta {{ $task->requester->name }}</div></td>
                        <td class="p-3 {{ $task->isLate() ? 'font-semibold text-red-700' : '' }}">{{ $task->due_at?->translatedFormat('j M H.i') ?? '—' }}@if ($task->isLate())<div class="text-xs">Terlambat</div>@endif</td>
                        <td class="p-3"><x-messenger-status :status="$task->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-10 text-center text-muted">Belum ada tugas di kelompok ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $tasks->links() }}
</div>
@endsection
