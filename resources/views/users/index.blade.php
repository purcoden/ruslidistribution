@extends('layouts.app')

@section('title', 'Karyawan')

@section('content')
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="text-2xl font-bold tracking-tight">Master karyawan</h1><p class="text-muted">{{ $activeCompany->name }} · hak akses mengikuti jabatan</p></div>
        <div class="flex gap-2">
            @can('users.view')<a href="{{ route('roles.index') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Jabatan &amp; izin</a>@endcan
            @if ($canCreate)<a href="{{ route('users.create') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Tambah karyawan</a>@endif
        </div>
    </header>

    <x-section-tabs group="access" active="users.index" />

    @if (session('temp_password'))
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-5" role="alert">
            <h2 class="font-semibold text-amber-900">Kata sandi sementara untuk {{ session('temp_password')['email'] }}</h2>
            <p class="mt-1 font-mono text-lg font-bold tracking-wider text-ink" data-testid="temp-password">{{ session('temp_password')['password'] }}</p>
            <p class="mt-1 text-sm text-amber-900">Catat dan sampaikan lewat jalur aman. Kata sandi ini <strong>hanya tampil sekali</strong>; pengguna wajib menggantinya saat masuk pertama.</p>
        </section>
    @endif

    <div class="overflow-x-auto rounded-xl border border-line bg-white">
        <table class="w-full min-w-[900px] text-left text-sm">
            <thead class="border-b border-line text-xs uppercase tracking-wide text-muted">
                <tr><th class="w-12 p-3">No.</th><th class="p-3">Nama</th><th class="p-3">Email</th><th class="p-3">No. telepon</th><th class="p-3">Perusahaan</th><th class="p-3">Cabang</th><th class="p-3">Jabatan</th><th class="p-3">Status</th><th class="p-3 text-right">Aksi</th></tr>
            </thead>
            <tbody>
                @foreach ($memberships as $m)
                    <tr class="border-b border-line align-top last:border-0">
                        <td class="p-3 tabular-nums text-muted">{{ $loop->iteration }}</td>
                        <td class="p-3 font-semibold">{{ $m->user->name }} @if ($m->user->is(auth()->user()))<span class="text-xs font-normal text-muted">(Anda)</span>@endif</td>
                        <td class="p-3">{{ $m->user->email }}</td>
                        <td class="p-3">{{ $m->user->phone ?: '—' }}</td>
                        <td class="p-3">{{ $m->user->companies->pluck('code')->sort()->join(', ') }}</td>
                        <td class="p-3">{{ $m->branch?->name ?? 'Semua cabang' }}</td>
                        <td class="p-3">{{ $m->user->roles->map(fn ($r) => \App\Support\Enums\Role::labelFor($r->name))->join(', ') ?: 'Tanpa jabatan' }}</td>
                        <td class="p-3"><span @class(['rounded px-2 py-0.5 text-xs font-semibold', 'bg-brand-50 text-brand-700' => $m->active, 'bg-canvas text-muted' => ! $m->active])>{{ $m->active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="p-3">
                            @if ($canUpdate)
                                <div class="flex flex-wrap justify-end gap-2">
                                    @can('audit_logs.view')<a href="{{ route('activity.index', ['user_id' => $m->user_id]) }}" class="flex min-h-9 items-center rounded-lg border border-line px-3 text-xs font-medium">Aktivitas</a>@endcan
                                    <a href="{{ route('users.edit', $m) }}" class="flex min-h-9 items-center rounded-lg border border-line px-3 text-xs font-medium">Ubah</a>
                                    @unless ($m->user->is(auth()->user()))
                                        <form method="POST" action="{{ route('users.reset-password', $m) }}" data-confirm-title="Reset kata sandi {{ e($m->user->email) }}?" data-confirm-message="Semua sesinya akan keluar." data-confirm-ok="Reset" data-danger>@csrf
                                            <button class="min-h-9 rounded-lg border border-line px-3 text-xs font-medium">Reset sandi</button></form>
                                    @endunless
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
