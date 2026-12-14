@extends('layouts.app')

@section('title', 'Perusahaan & Cabang')

@section('content')
    <div class="mx-auto flex max-w-5xl flex-col gap-6">
        <header>
            <h1 class="text-2xl font-bold tracking-tight">Perusahaan &amp; Cabang</h1>
            <p class="text-muted">Perusahaan yang bisa Anda akses dan cabang di perusahaan aktif.</p>
        </header>

        <section class="grid gap-4 md:grid-cols-3" aria-label="Perusahaan">
            @foreach ($userCompanies as $company)
                <article @class([
                    'flex flex-col gap-3 rounded-xl border bg-white p-5',
                    'border-brand-600 ring-1 ring-brand-600' => $company->is($activeCompany),
                    'border-line' => ! $company->is($activeCompany),
                ])>
                    <div class="flex items-center gap-3">
                        <img src="{{ asset($company->logo_path) }}" alt="" class="size-14 object-contain">
                        <div class="leading-tight">
                            <h2 class="font-semibold">{{ $company->name }}</h2>
                            <p class="font-mono text-sm text-muted">{{ $company->code }}</p>
                        </div>
                    </div>
                    <dl class="grid grid-cols-2 gap-2 text-sm">
                        <dt class="text-muted">Awalan quotation</dt>
                        <dd class="text-right font-mono">{{ $company->quote_prefix }}</dd>
                        <dt class="text-muted">Margin minimum</dt>
                        <dd class="text-right font-mono">{{ rtrim(rtrim($company->min_margin_pct, '0'), '.') }}%</dd>
                    </dl>
                    @if ($company->is($activeCompany))
                        <span class="self-start rounded-md bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">Perusahaan aktif</span>
                    @endif
                </article>
            @endforeach
        </section>

        <section class="grid gap-5 lg:grid-cols-3" aria-label="Profil perusahaan aktif">
            <div class="rounded-xl border border-line bg-white p-5 lg:col-span-2">
                <h2 class="mb-3 font-semibold">Profil {{ $activeCompany->name }}</h2>
                @if ($canUpdate)
                    <form method="POST" action="{{ route('companies.update') }}" class="grid gap-3 sm:grid-cols-2" data-confirm-title="Simpan profil perusahaan?" data-confirm-message="Berlaku untuk quotation baru dan kop surat." data-confirm-ok="Simpan">
                        @csrf @method('PUT')
                        <x-field name="name" label="Nama perusahaan" required :value="$activeCompany->name" maxlength="120" />
                        <x-field name="legal_name" label="Nama badan hukum (kop surat)" :value="$activeCompany->legal_name" maxlength="190" />
                        <x-field name="quote_prefix" label="Awalan nomor quotation" required :value="$activeCompany->quote_prefix" maxlength="16" hint="Huruf besar, angka, serta / . -" />
                        <x-field name="min_margin_pct" label="Batas margin minimum (%)" required inputmode="decimal" :value="rtrim(rtrim($activeCompany->min_margin_pct, '0'), '.')" hint="Di bawah ini, quotation butuh persetujuan." />
                        <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Simpan profil</button></div>
                    </form>
                @else
                    <dl class="grid grid-cols-2 gap-2 text-sm"><dt class="text-muted">Badan hukum</dt><dd class="text-right">{{ $activeCompany->legal_name ?? '—' }}</dd></dl>
                    <p class="mt-2 text-xs text-muted">Profil hanya bisa diubah oleh yang berhak mengelola perusahaan.</p>
                @endif
            </div>
            <div class="rounded-xl border border-line bg-white p-5" aria-label="Kop surat">
                <h2 class="mb-3 font-semibold">Kop surat PDF dan email</h2>
                <div class="rounded-lg border border-line p-4">
                    <div class="flex items-center gap-3"><img src="{{ asset($activeCompany->logo_path) }}" alt="" class="size-12 object-contain"><div class="leading-tight"><div class="font-bold">{{ $activeCompany->name }}</div><div class="text-xs text-muted">{{ $activeCompany->legal_name ?? $activeCompany->name }}</div></div></div>
                    <div class="mt-3 border-t border-line pt-2 font-mono text-xs text-muted">Contoh nomor: {{ $activeCompany->quote_prefix }}-2026-0001</div>
                </div>
                <p class="mt-2 text-xs text-muted">Logo dan nama ini dipakai di PDF quotation dan email blast perusahaan ini.</p>
            </div>
        </section>

        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Cabang {{ $activeCompany->name }}</h2>
            <div class="overflow-x-auto">
                <table class="w-full min-w-96 text-sm">
                    <thead>
                        <tr class="border-b border-line text-left text-xs uppercase tracking-wide text-muted">
                            <th class="w-12 py-2 pr-4 font-semibold">No.</th>
                            <th class="py-2 pr-4 font-semibold">Kode</th>
                            <th class="py-2 pr-4 font-semibold">Nama</th>
                            <th class="py-2 font-semibold">Status</th>
                            @if ($canUpdate)<th class="py-2 font-semibold"><span class="sr-only">Ubah</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($branches as $branch)
                            <tr class="border-b border-line/60 last:border-0">
                                <td class="py-2.5 pr-4 tabular-nums text-muted">{{ $loop->iteration }}</td>
                                <td class="py-2.5 pr-4 font-mono">{{ $branch->code }}</td>
                                <td class="py-2.5 pr-4">{{ $branch->name }}</td>
                                <td class="py-2.5">
                                    <span @class([
                                        'rounded-md px-2 py-0.5 text-xs font-semibold',
                                        'bg-brand-50 text-brand-700' => $branch->active,
                                        'bg-canvas text-muted' => ! $branch->active,
                                    ])>{{ $branch->active ? 'Aktif' : 'Nonaktif' }}</span>
                                </td>
                                @if ($canUpdate)
                                    <td class="py-2.5">
                                        <form method="POST" action="{{ route('companies.branches.update', $branch) }}" class="flex flex-wrap items-center gap-2" data-confirm-title="Simpan cabang?" data-confirm-message="Perubahan nama dan status cabang disimpan." data-confirm-ok="Simpan">
                                            @csrf @method('PUT')
                                            <input name="name" value="{{ $branch->name }}" maxlength="120" aria-label="Nama cabang {{ $branch->code }}" class="h-10 w-40 rounded-lg border border-line px-2 text-sm">
                                            <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="active" value="1" @checked($branch->active) class="size-4 rounded border-line text-brand-600"> Aktif</label>
                                            <button class="min-h-10 rounded-lg border border-line px-3 text-xs font-medium">Simpan</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-6 text-center text-muted">Belum ada cabang.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @error('active')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            @if ($canCreate)
                <form method="POST" action="{{ route('companies.branches.store') }}" class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-5" data-confirm-title="Tambah cabang?" data-confirm-message="Cabang baru langsung bisa dipakai untuk pengguna dan data." data-confirm-ok="Tambah">
                    @csrf
                    <x-field name="code" label="Kode" required maxlength="8" placeholder="SBY" />
                    <x-field name="name" label="Nama cabang" required class="sm:col-span-2" maxlength="120" />
                    <x-field name="lat" label="Lintang (opsional)" inputmode="decimal" placeholder="-7.2575" />
                    <x-field name="lng" label="Bujur (opsional)" inputmode="decimal" placeholder="112.7521" />
                    <div class="sm:col-span-5"><button class="min-h-11 rounded-lg border border-line bg-white px-4 font-medium">+ Tambah cabang</button></div>
                </form>
            @endif
        </section>

        @if ($access['companies']->isNotEmpty())
            <section class="rounded-xl border border-line bg-white p-5" aria-label="Akses pengguna per perusahaan">
                <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                    <div><h2 class="font-semibold">Akses pengguna per perusahaan</h2><p class="text-sm text-muted">Satu orang bisa memegang beberapa perusahaan, dengan role berbeda di tiap perusahaan.</p></div>
                    @can('users.update')<a href="{{ route('users.index') }}" class="flex min-h-11 items-center rounded-lg border border-line px-4 text-sm font-medium">Ubah akses</a>@endcan
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[32rem] text-left text-sm">
                        <thead class="text-xs text-muted"><tr class="border-b border-line"><th class="w-12 py-2 pr-3">No.</th><th class="py-2 pr-3">Pengguna</th>@foreach ($access['companies'] as $c)<th class="py-2 pr-3">{{ $c->code }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($access['rows'] as $row)
                                <tr class="border-b border-line/60 last:border-0">
                                    <td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td>
                                    <td class="py-2 pr-3"><div class="font-medium">{{ $row['user']->name }}</div><div class="text-xs text-muted">{{ $row['user']->email }}</div></td>
                                    @foreach ($access['companies'] as $c)<td class="py-2 pr-3">{{ $row['roles'][$c->id] ?? '—' }}</td>@endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-xs text-muted">Pemilih perusahaan di sidebar hanya menampilkan perusahaan yang boleh diakses pengguna. Data tetap tercatat atas nama perusahaan yang sedang aktif.</p>
            </section>
        @endif

        <section class="grid gap-5 lg:grid-cols-2">
            <div class="rounded-xl border border-line bg-white p-5" aria-label="Aturan data antar perusahaan">
                <h2 class="mb-2 font-semibold">Aturan data antar perusahaan</h2>
                <ul class="flex list-disc flex-col gap-1.5 pl-5 text-sm text-muted">
                    <li><span class="text-ink">Data terpisah per perusahaan.</span> Customer, quotation, kunjungan, dan campaign tidak terlihat dari perusahaan lain.</li>
                    <li><span class="text-ink">Role per perusahaan.</span> Izin dan cakupan data mengikuti role di perusahaan yang sedang aktif.</li>
                    <li><span class="text-ink">Nomor quotation sendiri.</span> Awalan nomor berbeda untuk tiap perusahaan.</li>
                    <li><span class="text-ink">Semua tercatat.</span> Perubahan penting masuk audit log atas nama perusahaan terkait.</li>
                </ul>
            </div>
            <div class="rounded-xl border border-line bg-white p-5" aria-label="Siapa melihat apa">
                <h2 class="mb-2 font-semibold">Siapa melihat apa</h2>
                <dl class="flex flex-col gap-2 text-sm">
                    @foreach ($scopes as $s)<div class="flex justify-between gap-3"><dt class="font-medium">{{ $s['role'] }}</dt><dd class="text-right text-muted">{{ $s['scope'] }}</dd></div>@endforeach
                </dl>
                @can('users.view')<a href="{{ route('roles.index') }}" class="mt-3 inline-block text-sm text-brand-700 underline">Atur di Role &amp; Permission</a>@endcan
            </div>
        </section>
    </div>
@endsection
