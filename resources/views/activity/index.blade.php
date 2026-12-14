@extends('layouts.app')

@section('title', 'Activity log')

@section('content')
@php($filtered = collect($filters)->filter()->isNotEmpty())
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Activity log</h1>
            <p class="text-muted">Who did what in {{ $activeCompany->name }}, when, and from which IP address.</p>
        </div>
        @if ($canExport)
            <a href="{{ route('activity.export', array_filter($filters)) }}" class="flex min-h-11 items-center gap-2 rounded-lg border border-line bg-white px-4 text-sm font-medium hover:bg-canvas">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
                Export CSV
            </a>
        @endif
    </header>

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($summary as $label => $value)
            <div class="rounded-xl border border-line bg-white px-4 py-3">
                <dt class="text-xs text-muted">{{ $label }}</dt>
                <dd @class(['mt-0.5 text-2xl font-bold tabular-nums', 'text-red-700' => $value > 0 && in_array($label, ['Failed sign-ins today', 'Access denied today'], true)])>{{ number_format($value) }}</dd>
            </div>
        @endforeach
    </dl>

    <form method="GET" class="grid grid-cols-2 gap-3 rounded-xl border border-line bg-white p-4 lg:grid-cols-[2fr_1fr_1fr_1fr_1fr_auto]">
        <div class="col-span-2 flex flex-col gap-1.5 lg:col-span-1">
            <label for="q" class="text-sm font-medium">Search</label>
            <div class="relative">
                <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input id="q" name="q" type="search" value="{{ $filters['q'] }}" placeholder="Name, email, IP or description" class="h-11 w-full rounded-lg border border-line bg-white pl-9 pr-3 focus:border-brand-600 focus:ring-0">
            </div>
        </div>
        <x-select name="user_id" label="User" placeholder="All users" :options="$users" :value="$filters['user_id']" />
        <x-select name="event" label="Event" placeholder="All events" :options="$events" :value="$filters['event']" />
        <x-field name="from" label="From" type="date" :value="$filters['from']" />
        <x-field name="to" label="To" type="date" :value="$filters['to']" />
        <div class="col-span-2 flex items-end gap-2 lg:col-span-1">
            <button class="min-h-11 flex-1 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Apply</button>
            @if ($filtered)<a href="{{ route('activity.index') }}" class="flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-muted hover:bg-canvas">Clear</a>@endif
        </div>
    </form>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Activity">
        <div class="flex items-center justify-between border-b border-line px-4 py-3 text-sm">
            <span class="font-semibold">{{ number_format($logs->total()) }} {{ Str::plural('entry', $logs->total()) }}</span>
            <span class="text-xs text-muted">Times shown in {{ now()->format('T') }} ({{ str_replace('_', ' ', config('app.timezone')) }})</span>
        </div>

        @if ($logs->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <svg class="size-10 text-line" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 8v4l3 2"/><circle cx="12" cy="12" r="9"/></svg>
                <p class="font-semibold">No activity found</p>
                <p class="text-sm text-muted">{{ $filtered ? 'Try a different search or date range.' : 'Actions will appear here as people use the system.' }}</p>
            </div>
        @else
            {{-- Wide screens: table --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full text-left text-sm">
                    <thead class="bg-canvas/60 text-xs uppercase tracking-wide text-muted">
                        <tr><th class="px-4 py-2.5 font-semibold">Time</th><th class="px-4 py-2.5 font-semibold">User</th><th class="px-4 py-2.5 font-semibold">Action</th><th class="px-4 py-2.5 font-semibold">IP address</th></tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($logs as $log)
                            <tr class="align-top hover:bg-canvas/40">
                                <td class="whitespace-nowrap px-4 py-3">
                                    <div class="font-medium tabular-nums">{{ $log->created_at->format('j M Y') }}</div>
                                    <div class="text-xs tabular-nums text-muted" title="{{ $log->created_at->diffForHumans() }}">{{ $log->created_at->format('g:i:s a') }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2.5">
                                        <x-avatar :name="$log->user_name ?: $log->user_email" size="sm" />
                                        <div class="min-w-0 leading-tight">
                                            <div class="truncate font-medium">{{ $log->user_name ?? 'Unknown user' }}</div>
                                            <div class="truncate text-xs text-muted">{{ $log->user_email ?? '—' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <x-event-badge :event="$log->event" />
                                    <p class="mt-1 max-w-xl text-ink/90">{{ $log->description }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <div class="font-mono text-xs">{{ $log->ip_address ?? '—' }}</div>
                                    <div class="text-xs text-muted" title="{{ $log->user_agent }}">{{ \App\Support\UserAgent::describe($log->user_agent) }}</div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Small screens: list --}}
            <ul class="divide-y divide-line md:hidden">
                @foreach ($logs as $log)
                    <li class="flex gap-3 px-4 py-3">
                        <x-avatar :name="$log->user_name ?: $log->user_email" size="sm" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 leading-tight"><div class="truncate text-sm font-semibold">{{ $log->user_name ?? 'Unknown user' }}</div><div class="truncate text-xs text-muted">{{ $log->user_email ?? '—' }}</div></div>
                                <span class="shrink-0 text-xs tabular-nums text-muted">{{ $log->created_at->format('j M, g:i a') }}</span>
                            </div>
                            <div class="mt-1.5"><x-event-badge :event="$log->event" /></div>
                            <p class="mt-1 text-sm">{{ $log->description }}</p>
                            <p class="mt-1 font-mono text-xs text-muted">{{ $log->ip_address ?? '—' }} · <span class="font-sans">{{ \App\Support\UserAgent::describe($log->user_agent) }}</span></p>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($logs->hasPages())<div class="border-t border-line px-4 py-3">{{ $logs->links() }}</div>@endif
    </section>
</div>
@endsection
