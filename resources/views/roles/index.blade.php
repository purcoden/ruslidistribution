@extends('layouts.app')

@section('title', 'Roles & permissions')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header>
        <a href="{{ route('users.index') }}" class="text-sm text-muted underline">← Users</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Roles &amp; permissions</h1>
        <p class="text-muted">Applies to {{ $activeCompany->name }} only. The Administrator role is locked with every permission.</p>
    </header>

    <x-section-tabs group="access" active="roles.index" />

    @error('role')<p class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>@enderror

    @if ($canEdit)
        <form method="POST" action="{{ route('roles.store') }}" class="grid gap-3 rounded-xl border border-line bg-white p-5 sm:grid-cols-3" data-confirm-title="Create a new role?" data-confirm-message="Custom roles can be given permissions and assigned to users." data-confirm-ok="Create">
            @csrf
            <div class="sm:col-span-3"><h2 class="font-semibold">New role</h2><p class="text-sm text-muted">For example Warehouse Staff, Cashier or Finance. Set its permissions once it's created.</p></div>
            <x-field name="label" label="Role name" required maxlength="60" placeholder="e.g. Finance" />
            <x-select name="copy_from" label="Copy permissions from" placeholder="Start empty" :options="$copyable" />
            <div class="flex items-end"><button class="min-h-11 w-full rounded-lg border border-line bg-white px-4 font-medium">Create role</button></div>
        </form>
    @endif

    <div class="grid gap-5 lg:grid-cols-2">
        @foreach ($roles as $role)
            <form method="POST" action="{{ route('roles.update', $role['name']) }}" class="rounded-xl border border-line bg-white">
                @csrf @method('PUT')
                <div class="flex items-center justify-between gap-3 border-b border-line p-4">
                    <h2 class="font-semibold">{{ $role['label'] }} @if ($role['locked'])<span class="ml-1 rounded bg-canvas px-2 py-0.5 text-xs font-normal text-muted">Locked</span>@endif @if ($role['custom'])<span class="ml-1 rounded bg-brand-50 px-2 py-0.5 text-xs font-normal text-brand-700">Custom · {{ $role['members'] }} {{ Str::plural('user', $role['members']) }}</span>@endif</h2>
                </div>
                <div class="overflow-x-auto"><table class="w-full text-left text-sm">
                    <thead class="text-xs text-muted"><tr><th class="p-3">Module</th>@foreach ($actions as $letter => $name)<th class="p-2 text-center" title="{{ $name }}">{{ ucfirst($name) }}</th>@endforeach</tr></thead>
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
                        <button class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Save permissions</button>
                        @if ($role['custom'])
                            <button type="submit" formaction="{{ route('roles.destroy', $role['name']) }}" name="_method" value="DELETE" data-danger data-confirm-title="Delete the {{ $role['label'] }} role?" data-confirm-message="Only possible when no users have this role." data-confirm-ok="Delete" class="min-h-11 rounded-lg border border-red-300 px-4 text-sm font-medium text-red-700">Delete role</button>
                        @endif
                    </div>
                @endif
            </form>
        @endforeach
    </div>
</div>
@endsection
