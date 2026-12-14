@extends('layouts.app')

@section('title', 'Audit log')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="text-2xl font-bold tracking-tight">Audit log</h1><p class="text-muted">Jejak perubahan data di {{ $activeCompany->name }}. Tidak bisa diubah atau dihapus.</p></div>
        @if ($canExport)<a href="{{ route('audit.export', array_filter($filters)) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Ekspor Excel</a>@endif
    </header>

    <x-section-tabs group="audit" active="audit.index" />

    <form method="GET" class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
        <x-select name="user_id" label="Pengguna" placeholder="Semua" :options="$users->pluck('name', 'id')->all()" :value="$filters['user_id']" />
        <x-select name="action" label="Aksi" placeholder="Semua" :options="collect(['created', 'updated', 'deleted', 'permissions_changed', 'permissions_reset', 'extra_permissions_changed', 'role_created', 'role_deleted'])->mapWithKeys(fn ($a) => [$a => \App\Modules\Audit\Support\AuditPresenter::action($a)])->all()" :value="$filters['action']" />
        <x-select name="type" label="Objek" placeholder="Semua" :options="$types->all()" :value="$filters['type']" />
        <x-field name="from" label="Dari" type="date" :value="$filters['from']" />
        <x-field name="to" label="Sampai" type="date" :value="$filters['to']" />
        <div class="flex items-end"><button class="min-h-11 w-full rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Terapkan</button></div>
    </form>

    <section class="rounded-xl border border-line bg-white">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[860px] text-left text-sm">
                <thead class="border-b border-line text-xs uppercase tracking-wide text-muted">
                    <tr><th class="w-12 p-3">No.</th><th class="p-3">Waktu</th><th class="p-3">Pengguna</th><th class="p-3">Aksi</th><th class="p-3">Objek</th><th class="p-3">IP</th><th class="p-3 text-right">Rincian</th></tr>
                </thead>
                @forelse ($logs as $log)
                    @php($changes = \App\Modules\Audit\Support\AuditPresenter::changes($log))
                    <tbody x-data="{ open: false }" class="border-b border-line last:border-0">
                        <tr class="align-top hover:bg-canvas/60">
                            <td class="p-3 tabular-nums text-muted">{{ $logs->firstItem() + $loop->index }}</td>
                            <td class="p-3 font-mono text-xs text-muted">{{ $log->created_at->setTimezone(config('app.timezone'))->format('d/m/Y H:i:s') }}</td>
                            <td class="p-3 font-medium">{{ $log->user?->name ?? 'Sistem' }}</td>
                            <td class="p-3"><span @class(['rounded px-2 py-0.5 text-xs font-semibold', 'bg-green-100 text-green-800' => $log->action === 'created', 'bg-blue-100 text-blue-800' => $log->action === 'updated', 'bg-red-100 text-red-800' => $log->action === 'deleted', 'bg-canvas' => ! in_array($log->action, ['created', 'updated', 'deleted'])])>{{ \App\Modules\Audit\Support\AuditPresenter::action($log->action) }}</span></td>
                            <td class="p-3">{{ \App\Modules\Audit\Support\AuditPresenter::object($log->auditable_type) }} <span class="font-mono text-xs text-muted">#{{ $log->auditable_id }}</span></td>
                            <td class="p-3 font-mono text-xs text-muted">{{ $log->ip_address }}</td>
                            <td class="p-3 text-right">
                                @if ($changes)
                                    <button type="button" @click="open = !open" :aria-expanded="open" class="min-h-9 rounded-lg border border-line px-3 text-xs font-medium hover:bg-canvas" x-text="open ? 'Tutup' : 'Lihat {{ count($changes) }} perubahan'"></button>
                                @else
                                    <span class="text-xs text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                        @if ($changes)
                            <tr x-show="open" x-cloak>
                                <td></td>
                                <td colspan="6" class="px-3 pb-4">
                                    <table class="w-full overflow-hidden rounded-lg border border-line text-xs">
                                        <thead class="bg-canvas text-muted">
                                            <tr>
                                                <th class="w-10 p-2 text-left">No.</th><th class="p-2 text-left">Kolom</th>
                                                @if ($log->action !== 'created')<th class="p-2 text-left">Sebelum</th>@endif
                                                @if ($log->action !== 'deleted')<th class="p-2 text-left">{{ $log->action === 'created' ? 'Isi' : 'Sesudah' }}</th>@endif
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($changes as $c)
                                                <tr class="border-t border-line align-top">
                                                    <td class="p-2 tabular-nums text-muted">{{ $loop->iteration }}</td>
                                                    <td class="p-2 font-medium">{{ $c['field'] }}</td>
                                                    @if ($log->action !== 'created')<td class="p-2 text-red-800 {{ $log->action === 'updated' ? 'line-through decoration-red-300' : '' }}">{{ $c['before'] }}</td>@endif
                                                    @if ($log->action !== 'deleted')<td class="p-2 {{ $log->action === 'updated' ? 'font-medium text-green-800' : '' }}">{{ $c['after'] }}</td>@endif
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                @empty
                    <tbody><tr><td colspan="7" class="p-10 text-center text-sm text-muted">Tidak ada catatan.</td></tr></tbody>
                @endforelse
            </table>
        </div>
        <div class="p-3">{{ $logs->links() }}</div>
    </section>

</div>
@endsection
