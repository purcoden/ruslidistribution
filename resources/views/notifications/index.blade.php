@extends('layouts.app')

@section('title', 'Notifications')

@section('content')
@php
    $tones = ['security' => 'bg-red-50 text-red-600', 'role' => 'bg-violet-50 text-violet-700', 'company' => 'bg-amber-50 text-amber-700', 'user' => 'bg-brand-50 text-brand-700', 'stock' => 'bg-emerald-50 text-emerald-700', 'purchasing' => 'bg-sky-50 text-sky-700'];
    $icons = [
        'stock' => 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
        'purchasing' => 'M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h5',
        'security' => 'M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6zM12 9v4M12 16v.01',
        'role' => 'M10.8 12.2L19 4M16 7l2 2M14 9l2 2M8 19a4 4 0 100-8 4 4 0 000 8z',
        'company' => 'M3 21h18M5 21V5h8v16M13 9h6v12',
        'user' => 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21a8 8 0 0116 0',
    ];
@endphp
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Notifications</h1>
            <p class="text-muted">{{ $unreadCount > 0 ? $unreadCount.' unread' : 'You\'re all caught up.' }}</p>
        </div>
        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}" data-no-dialog>@csrf
                <button class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium hover:bg-canvas">Mark all as read</button>
            </form>
        @endif
    </header>

    <nav class="flex gap-2" aria-label="Filter">
        <a href="{{ route('notifications.index') }}" @class(['flex min-h-10 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => ! $unreadOnly, 'border-line bg-white' => $unreadOnly]) @unless ($unreadOnly) aria-current="page" @endunless>All</a>
        <a href="{{ route('notifications.index', ['filter' => 'unread']) }}" @class(['flex min-h-10 items-center gap-2 rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $unreadOnly, 'border-line bg-white' => ! $unreadOnly]) @if ($unreadOnly) aria-current="page" @endif>Unread @if ($unreadCount > 0)<span @class(['rounded-full px-1.5 text-xs', 'bg-white/20' => $unreadOnly, 'bg-canvas' => ! $unreadOnly])>{{ $unreadCount }}</span>@endif</a>
    </nav>

    <section class="overflow-hidden rounded-xl border border-line bg-white">
        @if ($notifications->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-16 text-center">
                <svg class="size-10 text-line" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1112 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 003.4 0"/></svg>
                <p class="font-semibold">{{ $unreadOnly ? 'No unread notifications' : 'No notifications yet' }}</p>
                <p class="text-sm text-muted">Changes to users, roles and your account will show up here.</p>
            </div>
        @else
            <x-card-list id="notification-cards" :paginator="$notifications" label="Notifications" everywhere>
                @foreach ($notifications as $n)
                    @php($kind = $n->data['kind'] ?? 'user')
                    <li><a href="{{ route('notifications.open', $n->id) }}" @class(['flex gap-4 px-4 py-4 hover:bg-canvas sm:px-5', 'bg-brand-50/50' => $n->read_at === null])>
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full {{ $tones[$kind] ?? $tones['user'] }}">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icons[$kind] ?? $icons['user'] }}"/></svg>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-start justify-between gap-3">
                                <span @class(['text-[15px] leading-snug', 'font-semibold' => $n->read_at === null, 'font-medium' => $n->read_at !== null])>{{ $n->data['title'] ?? 'Notification' }}</span>
                                <span class="shrink-0 text-xs text-muted" title="{{ $n->created_at->format('j M Y, g:i a') }}">{{ $n->created_at->diffForHumans() }}</span>
                            </span>
                            <span class="mt-1 block whitespace-pre-line text-sm text-muted">{{ $n->data['body'] ?? '' }}</span>
                            @if ($company = $companies[$n->data['company_id'] ?? 0] ?? null)<span class="mt-1.5 inline-block rounded bg-canvas px-2 py-0.5 text-xs text-muted">{{ $company }}</span>@endif
                        </span>
                        @if ($n->read_at === null)<span class="mt-2 size-2 shrink-0 rounded-full bg-brand-600" aria-label="Unread"></span>@endif
                    </a></li>
                @endforeach
            </x-card-list>
            @if ($notifications->hasPages())<div class="hidden border-t border-line px-4 py-3 lg:block">{{ $notifications->links() }}</div>@endif
        @endif
    </section>
</div>
@endsection
