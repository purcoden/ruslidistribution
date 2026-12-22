@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
@php($hour = now()->hour)
<div class="mx-auto flex max-w-6xl flex-col gap-6">
    <header>
        <p class="text-sm text-muted">{{ now()->format('l j F Y') }}</p>
        <h1 class="mt-0.5 text-2xl font-bold tracking-tight">Good {{ $hour < 12 ? 'morning' : ($hour < 18 ? 'afternoon' : 'evening') }}, {{ $firstName }}</h1>
    </header>

    <section class="relative overflow-hidden rounded-2xl bg-brand-900 p-6 text-white sm:p-8" aria-labelledby="group-title">
        <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-4">
                <img src="{{ \App\Support\BrandAsset::url(config('group.logo')) }}" alt="" class="size-16 shrink-0 rounded-2xl bg-white object-contain p-1.5">
                <div>
                    <h2 id="group-title" class="text-xl font-bold sm:text-2xl">{{ config('group.name') }}</h2>
                    <p class="mt-0.5 text-sm uppercase tracking-[0.2em] text-brand-mute">{{ config('group.tagline') }}</p>
                </div>
            </div>
            <div class="text-sm text-brand-text sm:text-right">
                <p>You're working in</p>
                <p class="text-base font-semibold text-white">{{ $activeCompany->name }}</p>
                <p>as {{ $roleName }}</p>
            </div>
        </div>
    </section>

    @if ($work !== [])
        <section aria-labelledby="work-title" class="flex flex-col gap-3">
            <h2 id="work-title" class="text-lg font-semibold">Needs attention <span class="text-sm font-normal text-muted">· {{ $activeCompany->name }}</span></h2>
            <div @class(['grid grid-cols-2 gap-3', 'sm:grid-cols-3 lg:grid-cols-5' => count($work) === 5, 'lg:grid-cols-4' => count($work) !== 5])>
                @foreach ($work as [$label, $count, $url, $tone])
                    <a href="{{ $url }}" class="flex flex-col gap-1 rounded-xl border border-line bg-white p-4 hover:border-brand-300">
                        <span @class(['text-2xl font-bold tabular-nums', 'text-muted' => ! $count, 'text-red-700' => $count && $tone === 'danger', 'text-amber-700' => $count && $tone === 'warning', 'text-brand-700' => $count && $tone === 'info'])>{{ $count }}</span>
                        <span class="text-sm text-muted">{{ $label }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <section aria-labelledby="companies-title" class="flex flex-col gap-3">
        <div class="flex items-end justify-between gap-3">
            <div>
                <h2 id="companies-title" class="text-lg font-semibold">Our businesses</h2>
                <p class="text-sm text-muted">{{ config('group.short_name') }} companies you have access to.</p>
            </div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($userCompanies as $company)
                @php($active = $company->is($activeCompany))
                <article @class(['flex items-center gap-4 rounded-xl border bg-white p-4', 'border-brand-600 ring-1 ring-brand-600' => $active, 'border-line' => ! $active])>
                    <img src="{{ \App\Support\BrandAsset::url($company->logo_path) }}" alt="" class="h-20 w-auto shrink-0 rounded-lg">
                    <div class="flex min-w-0 flex-1 flex-col gap-2">
                        <h3 class="font-semibold leading-tight">{{ $company->name }}</h3>
                        @if ($active)
                            <span class="self-start rounded-md bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">Current</span>
                        @else
                            <form method="POST" action="{{ route('company.switch') }}" data-confirm-title="Switch to {{ $company->name }}?" data-confirm-message="Your role and permissions will follow this company." data-confirm-ok="Switch" data-loading-text="Switching company…">
                                @csrf
                                <input type="hidden" name="company_id" value="{{ $company->id }}">
                                <button type="submit" class="min-h-9 rounded-lg border border-line px-3 text-xs font-medium hover:bg-canvas">Switch to this company</button>
                            </form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    @if ($canView && $stats !== [])
        <section aria-labelledby="stats-title" class="flex flex-col gap-3">
            <h2 id="stats-title" class="text-lg font-semibold">{{ $activeCompany->name }} at a glance</h2>
            <dl class="grid grid-cols-3 gap-3 sm:gap-4">
                @foreach ($stats as $label => $value)
                    <div class="rounded-xl border border-line bg-white p-3 sm:p-5">
                        <dt class="text-xs text-muted sm:text-sm">{{ $label }}</dt>
                        <dd class="mt-1 text-2xl font-bold tabular-nums sm:text-3xl">{{ number_format($value) }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    @if ($recentActivity !== null)
        <section aria-labelledby="activity-title" class="flex flex-col gap-3">
            <div class="flex items-end justify-between gap-3">
                <h2 id="activity-title" class="text-lg font-semibold">Recent activity</h2>
                <a href="{{ route('activity.index') }}" class="text-sm font-semibold text-brand-700 hover:underline">View all</a>
            </div>
            <div class="overflow-hidden rounded-xl border border-line bg-white">
                @forelse ($recentActivity as $log)
                    <div class="flex gap-3 border-b border-line px-4 py-3 last:border-0">
                        <x-avatar :name="$log->user_name ?: $log->user_email" size="sm" />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="text-sm font-semibold">{{ $log->user_name ?? $log->user_email ?? 'Unknown user' }}</span>
                                <x-event-badge :event="$log->event" />
                            </div>
                            <p class="mt-0.5 truncate text-sm text-muted" title="{{ $log->description }}">{{ $log->description }}</p>
                        </div>
                        <div class="shrink-0 text-right text-xs text-muted">
                            <div>{{ $log->created_at->diffForHumans(short: true) }}</div>
                            <div class="font-mono">{{ $log->ip_address }}</div>
                        </div>
                    </div>
                @empty
                    <p class="px-4 py-8 text-center text-sm text-muted">No activity yet.</p>
                @endforelse
            </div>
        </section>
    @endif

    @php($shortcuts = collect([
        ['Users', 'Add users, change roles and reset passwords.', 'users.index', 'users.view'],
        ['Roles & permissions', 'Set what each role can do in the current company.', 'roles.index', 'users.view'],
        ['Company profile', 'Trading and legal name of the current company.', 'companies.index', 'companies.view'],
        ['Activity log', 'Every action, with user, email and IP address.', 'activity.index', 'activity.view'],
    ])->filter(fn ($s) => auth()->user()->can($s[3])))
    @if ($shortcuts->isNotEmpty())
        <section aria-labelledby="shortcut-title" class="flex flex-col gap-3">
            <h2 id="shortcut-title" class="text-lg font-semibold">Settings</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($shortcuts as [$label, $hint, $route])
                    <a href="{{ route($route) }}" class="group flex flex-col gap-1 rounded-xl border border-line bg-white p-5 hover:border-brand-600">
                        <span class="flex items-center justify-between font-semibold">{{ $label }}<span class="text-brand-600 transition-transform group-hover:translate-x-0.5" aria-hidden="true">→</span></span>
                        <span class="text-sm text-muted">{{ $hint }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
