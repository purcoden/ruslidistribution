@extends('layouts.app')

@section('title', 'Tiket IT')

@section('content')
@php($dur = fn ($s) => \App\Modules\Tickets\Support\Duration::human($s))
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="text-2xl font-bold tracking-tight">Tiket IT</h1><p class="text-muted">{{ $isStaff ? 'Laporan kendala PC, jaringan, email, sistem, dan lainnya' : 'Tiket kendala IT yang Anda ajukan' }}</p></div>
        <div class="flex flex-wrap gap-2">
            @if ($isIt)<a href="{{ route('tickets.my') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Tugas saya (HP)</a>@endif
            @if ($canReport)<a href="{{ route('tickets.report') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Laporan</a>@endif
            @if ($canCreate)<a href="{{ route('tickets.create') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Buat tiket</a>@endif
        </div>
    </header>

    <nav class="flex flex-wrap gap-2" aria-label="Status tiket">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('tickets.index', array_filter(['tab' => $key] + $filters)) }}" @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $tab === $key, 'border-line bg-white' => $tab !== $key])>{{ $label }} · {{ $counts[$key] }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('tickets.index') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4" aria-label="Filter">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-field name="q" label="Cari" placeholder="Judul atau nomor tiket" :value="$filters['q']" />
        @if ($companies->count() > 1)<x-select name="company" label="Perusahaan" placeholder="Semua perusahaan" :options="$companies->pluck('name', 'id')->all()" :value="$filters['company']" />@endif
        <x-select name="category" label="Kategori" placeholder="Semua kategori" :options="$categories" :value="$filters['category']" />
        @if ($isStaff)<x-select name="assignee" label="Staf IT" placeholder="Semua staf" :options="$assignees->pluck('name', 'id')->all()" :value="$filters['assignee']" />@endif
        <button class="min-h-11 rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white">Terapkan</button>
        @if (array_filter($filters))<a href="{{ route('tickets.index', ['tab' => $tab]) }}" class="flex min-h-11 items-center px-2 text-sm text-muted underline">Reset</a>@endif
    </form>

    <div class="overflow-x-auto rounded-xl border border-line bg-white">
        <table class="w-full min-w-[820px] text-left text-sm">
            <thead class="border-b border-line text-xs uppercase tracking-wide text-muted">
                <tr><th class="w-12 p-3">No.</th><th class="p-3">Tiket</th><th class="p-3">Cabang</th><th class="p-3">Pemohon</th><th class="p-3">Staf IT</th><th class="p-3">Dibuat</th><th class="p-3">Durasi kerja</th><th class="p-3">Status</th></tr>
            </thead>
            <tbody>
                @forelse ($tickets as $ticket)
                    <tr class="border-b border-line align-top last:border-0">
                        <td class="p-3 tabular-nums text-muted">{{ $tickets->firstItem() + $loop->index }}</td>
                        <td class="p-3"><a href="{{ route('tickets.show', $ticket) }}" class="font-semibold text-brand-700 hover:underline">{{ $ticket->title }}</a>
                            <div class="font-mono text-xs text-muted">{{ $ticket->number }} · {{ $ticket->categoryLabel() }}@if ($ticket->onsite) · <span class="font-semibold text-blue-800">Kunjungan {{ $ticket->visitBranch?->name }}</span>@endif @if (in_array($ticket->priority, ['high', 'urgent'])) · <span class="font-semibold text-red-700">{{ $ticket->priorityLabel() }}</span>@endif</div></td>
                        <td class="p-3">{{ $ticket->branch?->name ?? '—' }}@if ($companies->count() > 1)<div class="text-xs text-muted">{{ $ticket->company->code }}</div>@endif</td>
                        <td class="p-3">{{ $ticket->requester->name }}</td>
                        <td class="p-3">{{ $ticket->assignee?->name ?? '—' }}</td>
                        <td class="p-3 text-muted">{{ $ticket->created_at->setTimezone(config('app.timezone'))->translatedFormat('j M H.i') }}</td>
                        <td class="p-3 tabular-nums">{{ $ticket->started_at ? $dur($ticket->workSeconds()) : '—' }}</td>
                        <td class="p-3"><x-ticket-status :status="$ticket->status" />@if ($ticket->slaBreached())<div class="mt-1"><span class="rounded bg-red-600 px-1.5 py-0.5 text-[10px] font-semibold text-white">Melewati SLA</span></div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="p-10 text-center text-muted">Belum ada tiket di kelompok ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $tickets->links() }}
</div>
@endsection
