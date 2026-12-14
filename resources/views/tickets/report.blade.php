@extends('layouts.app')

@section('title', 'Laporan Tiket IT')

@section('content')
@php($t = $report['total'])
@php($pct = fn ($v) => $v === null ? '—' : $v.'%')
@php($query = array_filter(['company' => $consolidated ? 'all' : $company->id, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')] + $filters))
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><a href="{{ route('tickets.index') }}" class="text-sm text-muted underline">← Tiket IT</a><h1 class="mt-1 text-2xl font-bold tracking-tight">Laporan Tiket IT</h1><p class="text-muted">{{ $from->translatedFormat('j M Y') }} – {{ $to->translatedFormat('j M Y') }} · {{ $consolidated ? 'Semua perusahaan (Bina Group)' : $company->name }}</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('tickets.report.pdf', $query) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Unduh PDF</a>
            <a href="{{ route('tickets.report.export', $query) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Unduh Excel</a>
        </div>
    </header>

    <form method="GET" class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4" aria-label="Filter laporan">
        @if ($companies->count() > 1)<x-select name="company" label="Perusahaan" :options="['all' => 'Semua perusahaan (gabungan)'] + $companies->pluck('name', 'id')->all()" :value="$consolidated ? 'all' : $company->id" />@endif
        <x-field name="from" label="Dari" type="date" :value="$from->format('Y-m-d')" />
        <x-field name="to" label="Sampai" type="date" :value="$to->format('Y-m-d')" />
        <x-select name="assignee" label="Staf IT" placeholder="Semua" :options="$staff->pluck('name', 'id')->all()" :value="$filters['assignee']" />
        <x-select name="category" label="Kategori" placeholder="Semua" :options="$categories" :value="$filters['category']" />
        <x-select name="priority" label="Prioritas" placeholder="Semua" :options="$priorities" :value="$filters['priority']" />
        <x-select name="status" label="Status" placeholder="Semua" :options="$statuses" :value="$filters['status']" />
        @unless ($consolidated)<x-select name="branch" label="Cabang" placeholder="Semua" :options="$branches->pluck('name', 'id')->all()" :value="$filters['branch']" />@endunless
        <button class="min-h-11 rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white">Terapkan</button>
    </form>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan">
        @foreach ([['Tiket', $t['tickets']], ['Selesai', $t['resolved'].' ('.$pct($t['resolved_pct']).')'], ['Sedang dikerjakan / terkendala', $t['in_progress'].' / '.$t['blocked']], ['Belum dikerjakan', $t['open']], ['Rata-rata respons', $duration($t['avg_response'])], ['Rata-rata durasi kerja', $duration($t['avg_work'])], ['Total durasi kerja', $duration($t['work_seconds'])], ['Waktu terkendala', $duration($t['blocked_seconds']).' · '.$t['with_blockers'].' tiket'], ['Kunjungan cabang', $t['onsite'].' · perjalanan '.$duration($t['avg_travel'])], ['Respons sesuai SLA', $pct($t['sla_response_pct'])], ['Selesai sesuai SLA', $pct($t['sla_resolve_pct']).' · '.$t['sla_breached_open'].' melewati'], ['Dibuka kembali', $t['reopened'].' tiket']] as [$label, $value])
            <div class="rounded-xl border border-line bg-white p-4"><div class="text-xs text-muted">{{ $label }}</div><div class="mt-1 text-xl font-bold tabular-nums">{{ $value }}</div></div>
        @endforeach
    </section>

    @foreach ([...($consolidated ? [['Per perusahaan', $report['byCompany'], 'Perusahaan']] : []), ['Per staf IT', $report['byAssignee'], 'Staf IT'], ['Per kategori kendala', $report['byCategory'], 'Kategori'], ['Per prioritas', $report['byPriority'], 'Prioritas'], ['Per cabang pemohon', $report['byBranch'], 'Cabang'], ['Kunjungan ke cabang (per cabang tujuan)', $report['byVisitBranch'], 'Cabang tujuan']] as [$heading, $rows, $label])
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">{{ $heading }}</h2>
            <div class="overflow-x-auto"><table class="w-full min-w-[820px] text-left text-sm">
                <thead class="text-xs text-muted"><tr class="border-b border-line"><th class="w-12 py-2 pr-3">No.</th><th class="py-2 pr-3">{{ $label }}</th><th class="pr-3 text-right">Tiket</th><th class="pr-3 text-right">Selesai</th><th class="pr-3 text-right">Selesai %</th><th class="pr-3 text-right">Respons</th><th class="pr-3 text-right">Durasi kerja</th><th class="pr-3 text-right">Total kerja</th><th class="pr-3 text-right">Terkendala</th><th class="text-right">Waktu terkendala</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="border-b border-line/60 last:border-0">
                            <td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-3 font-medium">{{ $row['name'] }}</td>
                            <td class="pr-3 text-right tabular-nums">{{ $row['tickets'] }}</td><td class="pr-3 text-right tabular-nums">{{ $row['resolved'] }}</td><td class="pr-3 text-right tabular-nums">{{ $pct($row['resolved_pct']) }}</td>
                            <td class="pr-3 text-right tabular-nums">{{ $duration($row['avg_response']) }}</td><td class="pr-3 text-right tabular-nums">{{ $duration($row['avg_work']) }}</td><td class="pr-3 text-right tabular-nums">{{ $duration($row['work_seconds']) }}</td>
                            <td class="pr-3 text-right tabular-nums {{ $row['with_blockers'] ? 'text-red-700' : '' }}">{{ $row['with_blockers'] }}</td><td class="text-right tabular-nums">{{ $duration($row['blocked_seconds']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="py-6 text-center text-muted">Tidak ada data pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    @endforeach

    <section class="rounded-xl border border-line bg-white p-5">
        <h2 class="mb-3 font-semibold">Kendala pengerjaan <span class="text-sm font-normal text-muted">· {{ $report['blockers']->count() }}</span></h2>
        <div class="overflow-x-auto"><table class="w-full min-w-[760px] text-left text-sm">
            <thead class="text-xs text-muted"><tr class="border-b border-line"><th class="w-10 py-2 pr-3">No.</th><th class="py-2 pr-3">Tiket</th><th class="pr-3">Staf IT</th><th class="pr-3">Alasan</th><th class="pr-3">Sejak</th><th class="text-right">Lama</th></tr></thead>
            <tbody>@forelse ($report['blockers'] as $b)<tr class="border-b border-line/60 align-top last:border-0"><td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-3"><a href="{{ route('tickets.show', $b['ticket']) }}" class="hover:underline">{{ $b['ticket']->title }}</a><div class="font-mono text-xs text-muted">{{ $b['ticket']->number }}</div></td><td class="pr-3">{{ $b['user'] }}</td><td class="pr-3">{{ $b['reason'] }}</td><td class="pr-3">{{ $b['at']->setTimezone(config('app.timezone'))->translatedFormat('j M H.i') }}</td><td class="text-right tabular-nums">{{ $duration($b['seconds']) }}@if ($b['ongoing'])<div class="text-xs text-red-700">masih terkendala</div>@endif</td></tr>@empty<tr><td colspan="6" class="py-6 text-center text-muted">Tidak ada kendala pada periode ini.</td></tr>@endforelse</tbody>
        </table></div>
    </section>

    <section class="rounded-xl border border-line bg-white p-5">
        <h2 class="mb-3 font-semibold">Rincian tiket <span class="text-sm font-normal text-muted">· {{ $report['tickets']->count() }}</span></h2>
        <div class="overflow-x-auto"><table class="w-full min-w-[900px] text-left text-sm">
            <thead class="text-xs text-muted"><tr class="border-b border-line"><th class="w-10 py-2 pr-3">No.</th><th class="py-2 pr-3">Tiket</th><th class="pr-3">Pemohon</th><th class="pr-3">Staf IT</th><th class="pr-3">Status</th><th class="pr-3 text-right">Respons</th><th class="pr-3 text-right">Durasi kerja</th><th class="text-right">Terkendala</th></tr></thead>
            <tbody>@forelse ($report['tickets'] as $x)<tr class="border-b border-line/60 align-top last:border-0"><td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-3"><a href="{{ route('tickets.show', $x) }}" class="font-medium hover:underline">{{ $x->title }}</a><div class="font-mono text-xs text-muted">{{ $x->number }} · {{ $x->categoryLabel() }}</div></td><td class="pr-3">{{ $x->requester?->name }}</td><td class="pr-3">{{ $x->assignee?->name ?? '—' }}</td><td class="pr-3"><x-ticket-status :status="$x->status" /></td><td class="pr-3 text-right tabular-nums">{{ $duration($x->responseSeconds()) }}</td><td class="pr-3 text-right tabular-nums">{{ $x->started_at ? $duration($x->workSeconds()) : '—' }}</td><td class="text-right tabular-nums">{{ $x->block_count ? $duration($x->blockedSeconds()).' ('.$x->block_count.'x)' : '—' }}</td></tr>@empty<tr><td colspan="8" class="py-6 text-center text-muted">Tidak ada tiket pada periode ini.</td></tr>@endforelse</tbody>
        </table></div>
    </section>
</div>
@endsection
