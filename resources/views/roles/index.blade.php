@extends('layouts.app')

@section('title', 'Jabatan & izin')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header>
        <a href="{{ route('users.index') }}" class="text-sm text-muted underline">← Karyawan</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Jabatan &amp; izin</h1>
        <p class="text-muted">Berlaku untuk {{ $activeCompany->name }} saja. Role Admin Group terkunci penuh. Cakupan data (milik sendiri / cabang / semua) tetap ditentukan oleh role, bukan izin ini.</p>
    </header>

    <x-section-tabs group="access" active="roles.index" />

    @error('role')<p class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>@enderror

    @if ($canEdit)
        <form method="POST" action="{{ route('roles.store') }}" class="grid gap-3 rounded-xl border border-line bg-white p-5 sm:grid-cols-4" data-confirm-title="Buat role baru?" data-confirm-message="Role kustom bisa diberi izin dan dipasang ke pengguna." data-confirm-ok="Buat">
            @csrf
            <div class="sm:col-span-4"><h2 class="font-semibold">Role kustom baru</h2><p class="text-sm text-muted">Untuk peran di luar lima role bawaan, misalnya Pricing atau Finance.</p></div>
            <x-field name="label" label="Nama role" required maxlength="60" placeholder="Mis. Pricing" />
            <x-select name="access_level" label="Cakupan data" required :options="$levels" />
            <x-select name="copy_from" label="Salin izin dari" placeholder="Mulai kosong" :options="$copyable" />
            <div class="flex items-end"><button class="min-h-11 w-full rounded-lg border border-line bg-white px-4 font-medium">Buat role</button></div>
        </form>
    @endif

    <div class="grid gap-5 lg:grid-cols-2">
        @foreach ($roles as $role)
            <form method="POST" action="{{ route('roles.update', $role['name']) }}" class="rounded-xl border border-line bg-white">
                @csrf @method('PUT')
                <div class="flex items-center justify-between gap-3 border-b border-line p-4">
                    <h2 class="font-semibold">{{ $role['label'] }} @if ($role['locked'])<span class="ml-1 rounded bg-canvas px-2 py-0.5 text-xs font-normal text-muted">Terkunci</span>@endif @if ($role['custom'])<span class="ml-1 rounded bg-brand-50 px-2 py-0.5 text-xs font-normal text-brand-700">Kustom · {{ $levels[$role['level']] ?? '' }} · {{ $role['members'] }} pengguna</span>@endif</h2>
                </div>
                <div class="overflow-x-auto"><table class="w-full text-left text-sm">
                    <thead class="text-xs text-muted"><tr><th class="p-3">Modul</th>@foreach ($actions as $letter => $name)<th class="p-2 text-center" title="{{ $name }}">{{ ucfirst(substr($name, 0, 3)) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($modules as $module => [$label, $available])
                            <tr class="border-t border-line">
                                <td class="p-3">{{ $label }}</td>
                                @foreach ($actions as $letter => $name)
                                    <td class="p-2 text-center">
                                        @if (str_contains($available, $letter))
                                            <input type="checkbox" name="permissions[]" value="{{ $module }}.{{ $name }}" @checked(in_array("$module.$name", $role['has'])) @disabled($role['locked'] || ! $canEdit)
                                                   class="size-5 rounded border-line text-brand-600" aria-label="{{ $label }}: {{ $name }}">
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
                @if ($canEdit && ! $role['locked'])
                    <div class="flex gap-2 border-t border-line p-4">
                        <button class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Simpan izin</button>
                        @if ($role['custom'])
                            <button type="submit" formaction="{{ route('roles.destroy', $role['name']) }}" name="_method" value="DELETE" data-danger data-confirm-title="Hapus role {{ $role['label'] }}?" data-confirm-message="Hanya bisa bila tidak ada pengguna." data-confirm-ok="Hapus" class="min-h-11 rounded-lg border border-red-300 px-4 text-sm font-medium text-red-700">Hapus role</button>
                        @else
                            <button type="submit" formaction="{{ route('roles.reset', $role['name']) }}" class="min-h-11 rounded-lg border border-line px-4 text-sm font-medium">Kembalikan ke bawaan</button>
                        @endif
                    </div>
                @endif
            </form>
        @endforeach
    </div>
</div>
@endsection
