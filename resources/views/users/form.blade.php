@extends('layouts.app')

@php($editing = $membership !== null)
@php($defaultRole = collect($roles)->firstWhere('builtin', false)['value'] ?? $roles[0]['value'])
@section('title', $editing ? 'Ubah pengguna' : 'Tambah pengguna')

@section('content')
<div class="mx-auto flex max-w-xl flex-col gap-5">
    <header>
        <a href="{{ route('users.index') }}" class="text-sm text-muted underline">← Pengguna</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Ubah '.$membership->user->name : 'Tambah pengguna' }}</h1>
        @unless ($editing)<p class="text-muted">Bila email sudah terdaftar, pengguna itu ditambahkan ke perusahaan yang dipilih. Hak akses mengikuti role.</p>@endunless
    </header>

    <form method="POST" action="{{ $editing ? route('users.update', $membership) : route('users.store') }}" class="grid gap-4 rounded-xl border border-line bg-white p-5" x-data="{ role: '{{ old('role', $currentRole ?? $defaultRole) }}', rolePerms: @js($rolePermissions), extra: @js(old('extra_permissions', $extraPermissions)), grant: @js($canGrant),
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
        <x-field name="phone" label="No. telepon" type="tel" maxlength="20" :value="$editing ? $membership->user->phone : null" />
        <x-select name="role" label="Role" required x-model="role" :options="collect($roles)->mapWithKeys(fn ($r) => [$r['value'] => $r['label']])->all()" :value="$currentRole ?? $defaultRole" />

        @php($joinable = $editing ? $companies->reject(fn ($c) => in_array($c->id, $joinedCompanyIds, true))->values() : $companies)
        @if (! $editing && $companies->count() === 1)
            <input type="hidden" name="companies[]" value="{{ $activeCompany->id }}">
            <div class="flex flex-col gap-1.5"><span class="text-sm font-medium">Perusahaan</span><span class="h-11 rounded-lg border border-line bg-canvas px-3 py-2.5 text-base text-muted">{{ $activeCompany->name }}</span></div>
        @elseif ($joinable->isNotEmpty())
            @php($picked = array_map('intval', old($editing ? 'add_companies' : 'companies', $editing ? [] : [$activeCompany->id])))
            <fieldset class="flex flex-col gap-2 rounded-lg border border-line p-3">
                <legend class="px-1 text-sm font-medium">{{ $editing ? 'Tambahkan juga ke perusahaan lain' : 'Perusahaan' }}</legend>
                <p class="text-xs text-muted">Role yang sama berlaku di setiap perusahaan yang dicentang.</p>
                @error('companies')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                @foreach ($joinable as $c)
                    <label class="flex min-h-11 items-center gap-3 text-sm font-medium">
                        <input type="checkbox" name="{{ $editing ? 'add_companies' : 'companies' }}[]" value="{{ $c->id }}" @checked(in_array($c->id, $picked, true)) class="size-5 rounded border-line text-brand-600">
                        {{ $c->name }}
                    </label>
                @endforeach
            </fieldset>
        @endif

        <details class="rounded-lg border border-line" @if (count($extraPermissions)) open @endif>
            <summary class="flex min-h-11 cursor-pointer items-center px-3 text-sm font-medium">Izin khusus (lanjutan) <span class="ml-2 rounded bg-canvas px-2 py-0.5 text-xs text-muted" x-text="extra.length + ' tambahan'"></span></summary>
            <div class="border-t border-line p-3">
                <p class="mb-2 text-xs text-muted">Izin tambahan di atas role, khusus untuk pengguna ini. Izin yang sudah ikut role terkunci. Anda hanya bisa memberi izin yang Anda miliki.</p>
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
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Simpan' : 'Tambah pengguna' }}</button></div>
    </form>
</div>
@endsection
