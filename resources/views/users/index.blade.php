@extends('layouts.app')

@section('title', 'Users')

@section('content')
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="text-2xl font-bold tracking-tight">Users</h1><p class="text-muted">{{ $activeCompany->name }} · access follows each user's role</p></div>
        <div class="flex gap-2">
            @if ($canCreate)<a href="{{ route('users.create') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Add user</a>@endif
        </div>
    </header>

    <x-section-tabs group="access" active="users.index" />

    @if (session('temp_password'))
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-5" role="alert">
            <h2 class="font-semibold text-amber-900">Temporary password for {{ session('temp_password')['email'] }}</h2>
            <p class="mt-1 font-mono text-lg font-bold tracking-wider text-ink" data-testid="temp-password">{{ session('temp_password')['password'] }}</p>
            <p class="mt-1 text-sm text-amber-900">Note it down and share it securely. It is <strong>shown only once</strong>, and the user must change it at first sign-in.</p>
        </section>
    @endif

    <div class="overflow-x-auto rounded-xl border border-line bg-white">
        <table class="w-full min-w-[820px] text-left text-sm">
            <thead class="border-b border-line text-xs uppercase tracking-wide text-muted">
                <tr><th class="w-12 p-3">No.</th><th class="p-3">Name</th><th class="p-3">Email</th><th class="p-3">Phone</th><th class="p-3">Companies</th><th class="p-3">Role</th><th class="p-3">Status</th><th class="p-3 text-right">Actions</th></tr>
            </thead>
            <tbody>
                @foreach ($memberships as $m)
                    <tr class="border-b border-line align-top last:border-0">
                        <td class="p-3 tabular-nums text-muted">{{ $loop->iteration }}</td>
                        <td class="p-3 font-semibold">{{ $m->user->name }} @if ($m->user->is(auth()->user()))<span class="text-xs font-normal text-muted">(you)</span>@endif</td>
                        <td class="p-3">{{ $m->user->email }}</td>
                        <td class="p-3">{{ $m->user->phone ?: '—' }}</td>
                        <td class="p-3">{{ $m->user->companies->pluck('code')->sort()->join(', ') }}</td>
                        <td class="p-3">{{ $m->user->roles->map(fn ($r) => \App\Support\Enums\Role::labelFor($r->name))->join(', ') ?: 'No role' }}</td>
                        <td class="p-3"><span @class(['rounded px-2 py-0.5 text-xs font-semibold', 'bg-brand-50 text-brand-700' => $m->active, 'bg-canvas text-muted' => ! $m->active])>{{ $m->active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="p-3">
                            @if ($canUpdate)
                                <div class="flex flex-wrap justify-end gap-2">
                                    <a href="{{ route('users.edit', $m) }}" class="flex min-h-9 items-center rounded-lg border border-line px-3 text-xs font-medium">Edit</a>
                                    @unless ($m->user->is(auth()->user()))
                                        <form method="POST" action="{{ route('users.reset-password', $m) }}" data-confirm-title="Reset password for {{ e($m->user->email) }}?" data-confirm-message="They will be signed out everywhere." data-confirm-ok="Reset" data-danger>@csrf
                                            <button class="min-h-9 rounded-lg border border-line px-3 text-xs font-medium">Reset password</button></form>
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
