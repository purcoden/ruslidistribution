@extends('layouts.app')

@section('title', 'Users')

@section('content')
@php($filtered = collect($filters)->filter()->isNotEmpty())
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Users</h1>
            <p class="text-muted">People with access to {{ $activeCompany->name }}. What each person can do follows their role.</p>
        </div>
        @if ($canCreate)
            <a href="{{ route('users.create') }}" class="flex min-h-11 items-center gap-2 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Add user
            </a>
        @endif
    </header>

    <x-section-tabs group="access" active="users.index" />

    @if (session('temp_password'))
        <section class="flex gap-3 rounded-xl border border-amber-300 bg-amber-50 p-5" role="alert">
            <svg class="mt-0.5 size-5 shrink-0 text-amber-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>
            <div>
                <h2 class="font-semibold text-amber-900">Temporary password for {{ session('temp_password')['email'] }}</h2>
                <p class="mt-1 select-all font-mono text-lg font-bold tracking-wider text-ink" data-testid="temp-password">{{ session('temp_password')['password'] }}</p>
                <p class="mt-1 text-sm text-amber-900">Note it down and share it securely. It is <strong>shown only once</strong>, and the user must change it at first sign-in.</p>
            </div>
        </section>
    @endif

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($stats as [$label, $value, $tone])
            <div class="rounded-xl border border-line bg-white px-4 py-3">
                <dt class="flex items-center gap-1.5 text-xs text-muted">
                    @if ($tone)<span @class(['size-2 rounded-full', 'bg-emerald-500' => $tone === 'success', 'bg-ink/30' => $tone === 'muted'])></span>@endif
                    {{ $label }}
                </dt>
                <dd class="mt-0.5 text-2xl font-bold tabular-nums">{{ number_format($value) }}</dd>
            </div>
        @endforeach
    </dl>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="User list">
        @php($chips = array_filter([
            'role' => $filters['role'] ? ($roleOptions[$filters['role']] ?? $filters['role']) : null,
            'status' => $filters['status'] ? ucfirst($filters['status']) : null,
        ]))
        <x-filter-sheet :clear-url="route('users.index')" :chips="$chips" :searching="filled($filters['q'])" class="border-b border-line p-3 lg:grid-cols-[1fr_12rem_10rem_auto]">
            <x-slot:search>
                <label for="q" class="mb-1.5 block text-sm font-medium max-lg:sr-only">Search</label>
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input id="q" name="q" type="search" value="{{ $filters['q'] }}" placeholder="Name, email or phone" class="h-11 w-full rounded-lg border border-line bg-white pl-9 pr-3 focus:border-brand-600 focus:ring-0">
                </div>
            </x-slot:search>
            <x-select name="role" label="Role" placeholder="All roles" :options="$roleOptions" :value="$filters['role']" />
            <x-select name="status" label="Status" placeholder="Any status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :value="$filters['status']" />
        </x-filter-sheet>

        @if ($memberships->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <svg class="size-10 text-line" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0114 0M16 3.5a4 4 0 010 8.5M22 21a7 7 0 00-4-6.3"/></svg>
                <p class="font-semibold">{{ $filtered ? 'No users match your filters' : 'No users yet' }}</p>
                <p class="text-sm text-muted">{{ $filtered ? 'Try a different search, role or status.' : 'Add the first person who needs access to '.$activeCompany->name.'.' }}</p>
            </div>
        @else
            {{-- 1024px and up: table --}}
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">User</th>
                            <th class="px-4 py-2.5 font-semibold">Role</th>
                            <th class="px-4 py-2.5 font-semibold">Companies</th>
                            <th class="px-4 py-2.5 font-semibold">Status</th>
                            <th class="px-4 py-2.5 font-semibold">Last sign-in</th>
                            <th class="px-4 py-2.5"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($memberships as $m)
                            @php($u = $m->user)
                            <tr class="hover:bg-canvas/40">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <x-avatar :name="$u->name" />
                                        <div class="min-w-0 leading-tight">
                                            <div class="flex items-center gap-1.5 font-semibold">{{ $u->name }}@if ($u->is(auth()->user()))<span class="rounded bg-canvas px-1.5 py-px text-[11px] font-medium text-muted">You</span>@endif</div>
                                            <div class="truncate text-xs text-muted">{{ $u->email }}</div>
                                            @if ($u->phone)<div class="text-xs text-muted">{{ $u->phone }}</div>@endif
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    @forelse ($u->roles as $r)
                                        <span class="inline-flex rounded-md bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">{{ \App\Support\Enums\Role::labelFor($r->name) }}</span>
                                    @empty
                                        <span class="text-xs text-muted">No role</span>
                                    @endforelse
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex -space-x-1.5">
                                        @foreach ($u->companies as $c)
                                            <img src="{{ \App\Support\BrandAsset::url($c->logo_path) }}" alt="{{ $c->name }}" title="{{ $c->name }}" class="size-7 rounded-full border-2 border-white bg-white object-contain shadow-sm">
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span @class(['inline-flex items-center gap-1.5 text-xs font-semibold', 'text-emerald-700' => $m->active, 'text-muted' => ! $m->active])>
                                        <span @class(['size-2 rounded-full', 'bg-emerald-500' => $m->active, 'bg-ink/30' => ! $m->active])></span>{{ $m->active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($u->last_login_at)
                                        <div title="{{ $u->last_login_at->format('j M Y, g:i a') }}">{{ $u->last_login_at->diffForHumans() }}</div>
                                        <div class="font-mono text-xs text-muted">{{ $u->last_login_ip }}</div>
                                    @else
                                        <span class="text-xs text-muted">Never</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-1">
                                        @if ($canSeeActivity)
                                            <a href="{{ route('activity.index', ['user_id' => $u->id]) }}" class="flex size-9 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-ink" title="Activity" aria-label="Activity of {{ $u->name }}">
                                                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 8v4l3 2M3.05 11a9 9 0 11.5 4M3 4v5h5"/></svg>
                                            </a>
                                        @endif
                                        @if ($canUpdate)
                                            @unless ($u->is(auth()->user()))
                                                <form method="POST" action="{{ route('users.reset-password', $m) }}" data-confirm-title="Reset password for {{ e($u->email) }}?" data-confirm-message="They will be signed out everywhere and get a temporary password." data-confirm-ok="Reset" data-danger>@csrf
                                                    <button class="flex size-9 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-ink" title="Reset password" aria-label="Reset password for {{ $u->name }}">
                                                        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="M10.8 12.2L19 4M16 7l2 2M14 9l2 2"/></svg>
                                                    </button>
                                                </form>
                                            @endunless
                                            <a href="{{ route('users.edit', $m) }}" class="flex h-9 items-center rounded-lg border border-line px-3 text-xs font-semibold hover:bg-canvas">Edit</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Smaller screens: cards --}}
            <x-card-list id="user-cards" label="Users">
                @foreach ($memberships as $m)
                    @php($u = $m->user)
                    <x-mobile-card :href="$canUpdate ? route('users.edit', $m) : null" :title="$u->name.($u->is(auth()->user()) ? ' (you)' : '')" :subtitle="$u->email"
                                   :status="$m->active ? 'Active' : 'Inactive'" :tone="$m->active ? 'success' : 'neutral'"
                                   :meta="[$u->roles->map(fn ($r) => \App\Support\Enums\Role::labelFor($r->name))->join(', ') ?: 'No role', $u->companies->pluck('name')->join(', '), 'Last sign-in '.($u->last_login_at?->diffForHumans() ?? 'never')]">
                        <x-slot:media><x-avatar :name="$u->name" /></x-slot:media>
                        @if (($canUpdate && ! $u->is(auth()->user())) || $canSeeActivity)
                            <x-slot:more>
                                @if ($canSeeActivity)<x-action-sheet.item :href="route('activity.index', ['user_id' => $u->id])">View activity</x-action-sheet.item>@endif
                                @if ($canUpdate && ! $u->is(auth()->user()))
                                    <form method="POST" action="{{ route('users.reset-password', $m) }}" data-confirm-title="Reset password for {{ e($u->email) }}?" data-confirm-message="They will be signed out everywhere and get a temporary password." data-confirm-ok="Reset" data-danger>@csrf
                                        <x-action-sheet.item danger>Reset password</x-action-sheet.item>
                                    </form>
                                @endif
                            </x-slot:more>
                        @endif
                    </x-mobile-card>
                @endforeach
            </x-card-list>
        @endif

        <div class="border-t border-line px-4 py-2.5 text-xs text-muted">Showing {{ $memberships->count() }} of {{ $stats[0][1] }} {{ Str::plural('user', $stats[0][1]) }}</div>
    </section>
</div>
@endsection
