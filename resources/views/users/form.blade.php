@extends('layouts.app')

@php($editing = $membership !== null)
@section('title', $editing ? 'Ubah karyawan' : 'Tambah karyawan')

@section('content')
<div class="mx-auto flex max-w-xl flex-col gap-5">
    <header>
        <a href="{{ route('users.index') }}" class="text-sm text-muted underline">← Karyawan</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Ubah '.$membership->user->name : 'Tambah karyawan' }}</h1>
        @unless ($editing)<p class="text-muted">Bila email sudah terdaftar di perusahaan lain, karyawannya ditambahkan ke perusahaan yang dipilih. Hak akses mengikuti jabatan.</p>@endunless
    </header>

    <form method="POST" action="{{ $editing ? route('users.update', $membership) : route('users.store') }}" class="grid gap-4 rounded-xl border border-line bg-white p-5" x-data="{ role: '{{ old('role', $currentRole ?? 'sales') }}', branches: @js($branchesByCompany), branch: '{{ old('branch_id', $membership?->branch_id) }}', picked: @js(array_map('intval', old($editing ? 'add_companies' : 'companies', $editing ? [] : [$activeCompany->id]))), pickedBranch: @js(old('company_branches', [])), access: @js($roleAccess), rolePerms: @js($rolePermissions), extra: @js(old('extra_permissions', $extraPermissions)), grant: @js($canGrant),
                inRole(p) { return (this.rolePerms[this.role] || []).includes(p) },
                toggle(p, on) { this.extra = on ? [...new Set([...this.extra, p])] : this.extra.filter((x) => x !== p) } }">
        @csrf
        @if ($editing) @method('PUT') @endif
        <x-field name="name" label="Nama" required :value="$editing ? $membership->user->name : null" />
        @if ($editing)
            <div class="flex flex-col gap-1.5"><span class="text-sm font-medium">Email</span><span class="h-11 rounded-lg border border-line bg-canvas px-3 py-2.5 text-base text-muted">{{ $membership->user->email }}</span></div>
        @else
            <x-field name="email" label="Email" type="email" required />
        @endif
        <x-field name="phone" label="No. telepon" type="tel" :value="$editing ? $membership->user->phone : null" />
        @php($multi = ! $editing && $companies->count() > 1)
        @php($joinable = $editing ? $companies->reject(fn ($c) => in_array($c->id, $joinedCompanyIds, true))->values() : $companies)
        @if (! $multi)
            <div class="flex flex-col gap-1.5"><span class="text-sm font-medium">Perusahaan</span><span class="h-11 rounded-lg border border-line bg-canvas px-3 py-2.5 text-base text-muted">{{ $activeCompany->name }}</span></div>
        @endif
        <x-select name="role" label="Jabatan" required x-model="role" :options="collect($roles)->mapWithKeys(fn ($r) => [$r['value'] => $r['label']])->all()" :value="$currentRole ?? 'sales'" />
        @if (! $multi)
            <div x-show="access[role] !== 'all'" class="flex flex-col gap-1.5">
                <label for="branch_id" class="text-sm font-medium">Cabang</label>
                <select id="branch_id" name="branch_id" x-model="branch" class="h-11 rounded-lg border border-line bg-white px-3 text-base @error('branch_id') border-red-500 @enderror">
                    <option value="">Semua cabang (hanya bila jabatan mengizinkan)</option>
                    <template x-for="b in (branches[{{ $activeCompany->id }}] || [])" :key="b.id"><option :value="b.id" x-text="b.name" :selected="String(b.id) === String(branch)"></option></template>
                </select>
                <p class="text-xs text-muted">Sales, Supervisor, dan jabatan kustom wajib punya cabang. Admin Group dan Direksi selalu lintas cabang.</p>
                @error('branch_id')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
            </div>
        @endif

        @if ($joinable->isNotEmpty() && ($multi || $editing))
            <fieldset class="flex flex-col gap-3 rounded-lg border border-line p-3">
                <legend class="px-1 text-sm font-medium">{{ $editing ? 'Tambahkan juga ke perusahaan lain' : 'Perusahaan' }}</legend>
                <p class="text-xs text-muted">{{ $editing ? 'Jabatan yang sama berlaku di perusahaan yang dicentang.' : 'Satu karyawan bisa langsung terdaftar di beberapa perusahaan. Jabatan sama, cabang dipilih per perusahaan.' }}</p>
                @error('companies')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                @foreach ($joinable as $c)
                    <div class="flex flex-col gap-2 rounded-lg bg-canvas/60 p-3 sm:flex-row sm:items-center sm:justify-between">
                        <label class="flex min-h-11 items-center gap-3 text-sm font-medium"><input type="checkbox" name="{{ $editing ? 'add_companies' : 'companies' }}[]" value="{{ $c->id }}" x-model.number="picked" class="size-5 rounded border-line text-brand-600"> {{ $c->name }}</label>
                        <div x-show="picked.includes({{ $c->id }}) && access[role] !== 'all'" class="flex flex-col gap-1 sm:w-64">
                            <select name="company_branches[{{ $c->id }}]" x-model="pickedBranch[{{ $c->id }}]" aria-label="Cabang di {{ $c->name }}" class="h-11 rounded-lg border bg-white px-3 text-sm @error('company_branches.'.$c->id) border-red-500 @else border-line @enderror">
                                <option value="">Cabang…</option>
                                <template x-for="b in (branches[{{ $c->id }}] || [])" :key="b.id"><option :value="b.id" x-text="b.name"></option></template>
                            </select>
                            @error('company_branches.'.$c->id)<p class="text-xs text-red-600" role="alert">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @endforeach
            </fieldset>
        @endif

        <details class="rounded-lg border border-line" @if (count($extraPermissions)) open @endif>
            <summary class="flex min-h-11 cursor-pointer items-center px-3 text-sm font-medium">Izin khusus (lanjutan) <span class="ml-2 rounded bg-canvas px-2 py-0.5 text-xs text-muted" x-text="extra.length + ' tambahan'"></span></summary>
            <div class="border-t border-line p-3">
                <p class="mb-2 text-xs text-muted">Izin tambahan di atas jabatan ini, khusus untuk karyawan ini. Izin yang sudah ikut role terkunci. Anda hanya bisa memberi izin yang Anda miliki. Cakupan data tetap mengikuti jabatan.</p>
                <div class="overflow-x-auto"><table class="w-full text-left text-sm">
                    <thead class="text-xs text-muted"><tr><th class="py-1 pr-2">Modul</th>@foreach ($actions as $name)<th class="px-1 text-center" title="{{ $name }}">{{ ucfirst(substr($name, 0, 3)) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($modules as $module => [$label, $available])
                            <tr class="border-t border-line">
                                <td class="py-1.5 pr-2">{{ $label }}</td>
                                @foreach ($actions as $letter => $name)
                                    <td class="px-1 text-center">
                                        @if (str_contains($available, $letter))
                                            @php($perm = $module.'.'.$name)
                                            <input type="checkbox" name="extra_permissions[]" value="{{ $perm }}" class="size-5 rounded border-line text-brand-600"
                                                   :checked="inRole('{{ $perm }}') || extra.includes('{{ $perm }}')"
                                                   :disabled="inRole('{{ $perm }}') || !grant.includes('{{ $perm }}')"
                                                   @change="toggle('{{ $perm }}', $event.target.checked)" aria-label="{{ $label }}: {{ $name }}">
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </div>
        </details>
        @if ($editing)
            <label class="flex min-h-11 items-center gap-3 text-sm"><input type="checkbox" name="active" value="1" @checked(old('active', $membership->active)) class="size-5 rounded border-line text-brand-600"> Akun aktif di {{ $activeCompany->name }}</label>
        @endif
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Simpan' : 'Tambah karyawan' }}</button></div>
    </form>
</div>
@endsection
