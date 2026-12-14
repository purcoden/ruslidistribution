@extends('layouts.app')

@section('title', 'Laporan Messenger')

@section('content')
@php($m = fn ($v) => $v === null ? '—' : ($v >= 120 ? round($v / 60, 1).' jam' : $v.' mnt'))
@php($t = $report['total'])
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><a href="{{ route('messenger.index') }}" class="text-sm text-muted underline">← Messenger</a><h1 class="mt-1 text-2xl font-bold tracking-tight">Laporan Messenger</h1><p class="text-muted">{{ $from->translatedFormat('j M Y') }} – {{ $to->translatedFormat('j M Y') }} · {{ $activeCompany->name }}</p></div>
        @php($query = array_filter(['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')] + $filters))
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('messenger.report.pdf', $query) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Unduh PDF</a>
            <a href="{{ route('messenger.report.export', $query) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Unduh Excel</a>
        </div>
    </header>

    <form method="GET" class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4" aria-label="Filter laporan">
        <x-field name="from" label="Dari" type="date" :value="$from->format('Y-m-d')" />
        <x-field name="to" label="Sampai" type="date" :value="$to->format('Y-m-d')" />
        <x-select name="assignee" label="Messenger" placeholder="Semua" :options="$messengers->pluck('name', 'id')->all()" :value="$filters['assignee']" />
        <x-select name="branch" label="Cabang" placeholder="Semua" :options="$branches->pluck('name', 'id')->all()" :value="$filters['branch']" />
        <x-select name="kind" label="Jenis" placeholder="Semua" :options="$kinds" :value="$filters['kind']" />
        <button class="min-h-11 rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white">Terapkan</button>
    </form>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan">
        @foreach ([['Tugas', $t['tasks']], ['Selesai', $t['completed']], ['Tujuan selesai / gagal', $t['stops_done'].' / '.$t['stops_failed']], ['Tepat waktu', $t['on_time_pct'] === null ? '—' : $t['on_time_pct'].'%'], ['Rata-rata di lokasi', $m($t['avg_at_location'])], ['Rata-rata antar tujuan', $m($t['avg_between'])], ['Rata-rata kembali ke kantor', $m($t['avg_return'])], ['Respons (ditugaskan → tiba)', $m($t['avg_response'])]] as [$label, $value])
            <div class="rounded-xl border border-line bg-white p-4"><div class="text-xs text-muted">{{ $label }}</div><div class="mt-1 text-2xl font-bold tabular-nums">{{ $value }}</div></div>
        @endforeach
    </section>

    @foreach ([['Per messenger', $report['byMessenger'], 'Messenger'], ['Per jenis tugas', $report['byKind'], 'Jenis'], ['Per cabang', $report['byBranch'], 'Cabang']] as [$heading, $rows, $label])
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">{{ $heading }}</h2>
            <div class="overflow-x-auto"><table class="w-full min-w-[760px] text-left text-sm">
                <thead class="text-xs text-muted"><tr class="border-b border-line"><th class="w-12 py-2 pr-3">No.</th><th class="py-2 pr-3">{{ $label }}</th><th class="pr-3 text-right">Tugas</th><th class="pr-3 text-right">Selesai</th><th class="pr-3 text-right">Tujuan selesai</th><th class="pr-3 text-right">Gagal</th><th class="pr-3 text-right">Tepat waktu</th><th class="pr-3 text-right">Di lokasi</th><th class="pr-3 text-right">Antar tujuan</th><th class="text-right">Kembali</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="border-b border-line/60 last:border-0">
                            <td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-3 font-medium">{{ $row['name'] }}</td>
                            <td class="pr-3 text-right tabular-nums">{{ $row['tasks'] }}</td><td class="pr-3 text-right tabular-nums">{{ $row['completed'] }}</td><td class="pr-3 text-right tabular-nums">{{ $row['stops_done'] }}</td>
                            <td class="pr-3 text-right tabular-nums {{ $row['stops_failed'] ? 'text-red-700' : '' }}">{{ $row['stops_failed'] }}</td><td class="pr-3 text-right tabular-nums">{{ $row['on_time_pct'] === null ? '—' : $row['on_time_pct'].'%' }}</td>
                            <td class="pr-3 text-right tabular-nums">{{ $m($row['avg_at_location']) }}</td><td class="pr-3 text-right tabular-nums">{{ $m($row['avg_between']) }}</td><td class="text-right tabular-nums">{{ $m($row['avg_return']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="py-6 text-center text-muted">Tidak ada data pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    @endforeach

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Tugas terlambat <span class="text-sm font-normal text-muted">· {{ $report['late']->count() }}</span></h2>
            <div class="overflow-x-auto"><table class="w-full text-left text-sm">
                <thead class="text-xs text-muted"><tr class="border-b border-line"><th class="w-10 py-2 pr-3">No.</th><th class="py-2 pr-3">Tugas</th><th class="pr-3">Messenger</th><th>Tenggat</th></tr></thead>
                <tbody>@forelse ($report['late'] as $task)<tr class="border-b border-line/60 last:border-0"><td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-3"><a href="{{ route('messenger.show', $task) }}" class="hover:underline">{{ $task->title }}</a><div class="font-mono text-xs text-muted">{{ $task->number }}</div></td><td class="pr-3">{{ $task->assignee?->name ?? '—' }}</td><td>{{ $task->due_at?->translatedFormat('j M H.i') }}</td></tr>@empty<tr><td colspan="4" class="py-6 text-center text-muted">Tidak ada.</td></tr>@endforelse</tbody>
            </table></div>
        </section>
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Tujuan gagal <span class="text-sm font-normal text-muted">· {{ $report['failed']->count() }}</span></h2>
            <div class="overflow-x-auto"><table class="w-full text-left text-sm">
                <thead class="text-xs text-muted"><tr class="border-b border-line"><th class="w-10 py-2 pr-3">No.</th><th class="py-2 pr-3">Tujuan</th><th>Alasan</th></tr></thead>
                <tbody>@forelse ($report['failed'] as $row)<tr class="border-b border-line/60 last:border-0"><td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-3"><a href="{{ route('messenger.show', $row['task']) }}" class="hover:underline">{{ $row['stop']->name }}</a><div class="font-mono text-xs text-muted">{{ $row['task']->number }}</div></td><td>{{ $row['stop']->fail_reason }}</td></tr>@empty<tr><td colspan="3" class="py-6 text-center text-muted">Tidak ada.</td></tr>@endforelse</tbody>
            </table></div>
        </section>
    </div>
    @if ($t['proof_incomplete'] > 0)<p class="text-sm text-amber-800">{{ $t['proof_incomplete'] }} tujuan selesai tanpa foto padahal diminta (bukti belum lengkap).</p>@endif
</div>
@endsection
