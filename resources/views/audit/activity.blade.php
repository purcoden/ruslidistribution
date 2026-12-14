@extends('layouts.app')

@section('title', 'Log aktivitas')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="text-2xl font-bold tracking-tight">Audit &amp; Notifikasi</h1><p class="text-muted">Setiap aksi pengguna di {{ $activeCompany->name }}: masuk/keluar, perubahan, unduhan, dan akses ditolak.</p></div>
        @if ($canExport)<a href="{{ route('activity.export', array_filter($filters)) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Ekspor Excel</a>@endif
    </header>

    <x-section-tabs group="audit" active="activity.index" />

    <form method="GET" class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
        <x-select name="user_id" label="Pengguna" placeholder="Semua" :options="$users->pluck('name', 'id')->all()" :value="$filters['user_id']" />
        <x-select name="event" label="Kejadian" placeholder="Semua" :options="$events" :value="$filters['event']" />
        <x-field name="q" label="Cari aktivitas" :value="$filters['q']" />
        <x-field name="from" label="Dari" type="date" :value="$filters['from']" />
        <x-field name="to" label="Sampai" type="date" :value="$filters['to']" />
        <div class="flex items-end"><button class="min-h-11 w-full rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Terapkan</button></div>
    </form>

    <section class="rounded-xl border border-line bg-white">
        <div class="overflow-x-auto"><table class="w-full min-w-[760px] text-left text-sm">
            <thead class="border-b border-line text-xs text-muted"><tr><th class="w-12 p-3">No.</th><th class="p-3">Waktu</th><th class="p-3">Pengguna</th><th class="p-3">Aktivitas</th><th class="p-3">Status</th><th class="p-3">IP</th></tr></thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr class="border-b border-line align-top">
                        <td class="p-3 tabular-nums text-muted">{{ (method_exists($logs, 'firstItem') ? $logs->firstItem() : 1) + $loop->index }}</td>
                        <td class="p-3 font-mono text-xs text-muted">{{ $log->created_at->setTimezone(config('app.timezone'))->format('d/m/Y H:i:s') }}</td>
                        <td class="p-3 font-medium">{{ $log->user?->name ?? ($log->meta['email'] ?? 'Tidak dikenal') }}</td>
                        <td class="p-3"><span @class(['mr-1 rounded px-2 py-0.5 text-xs font-semibold', 'bg-brand-50 text-brand-700' => in_array($log->event, ['login', 'action', 'download']), 'bg-red-100 text-red-800' => in_array($log->event, ['login_failed', 'login_blocked', 'forbidden', 'failed', 'password_reset_failed']), 'bg-canvas text-muted' => in_array($log->event, ['logout', 'password_reset'])])>{{ $events[$log->event] ?? $log->event }}</span>{{ $log->label }}
                            @if (! empty($log->meta['fields']))<div class="mt-0.5 text-xs text-muted">Isian: {{ implode(', ', $log->meta['fields']) }}</div>@endif
                            <div class="font-mono text-xs text-muted">{{ $log->method }} {{ $log->path }}</div></td>
                        <td class="p-3 font-mono text-xs">{{ $log->status }}</td>
                        <td class="p-3 font-mono text-xs text-muted" title="{{ $log->user_agent }}">{{ $log->ip }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-10 text-center text-muted">Tidak ada aktivitas.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="p-3">{{ $logs->links() }}</div>
    </section>
</div>
@endsection
