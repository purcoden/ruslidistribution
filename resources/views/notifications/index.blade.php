@extends('layouts.app')

@section('title', 'Notifikasi')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="text-2xl font-bold tracking-tight">Notifikasi</h1><p class="text-muted">{{ $activeCompany->name }} · {{ $unread }} belum dibaca</p></div>
        <div class="flex flex-wrap gap-2">
        <a href="{{ route('notifications.settings') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Aturan notifikasi</a>
        @if ($unread > 0)<form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-medium">Tandai semua dibaca</button></form>@endif
        </div>
    </header>

    <x-section-tabs group="audit" active="notifications.index" />

    <nav class="flex gap-2" aria-label="Filter">
        @foreach (['all' => 'Semua', 'unread' => 'Belum dibaca'] as $key => $label)
            <a href="{{ route('notifications.index', array_filter(['tab' => $key, 'cat' => $cat])) }}" @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $tab === $key, 'border-line bg-white' => $tab !== $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <nav class="-mx-4 overflow-x-auto px-4" aria-label="Kategori"><div class="flex min-w-max gap-2">
        <a href="{{ route('notifications.index', array_filter(['tab' => $tab])) }}" @class(['flex min-h-10 items-center rounded-full border px-3 text-sm', 'border-brand-900 bg-brand-900 text-white' => ! $cat, 'border-line bg-white' => $cat])>Semua kategori</a>
        @foreach ($categories as $c)
            <a href="{{ route('notifications.index', array_filter(['tab' => $tab, 'cat' => $c])) }}" @class(['flex min-h-10 items-center rounded-full border px-3 text-sm', 'border-brand-900 bg-brand-900 text-white' => $cat === $c, 'border-line bg-white' => $cat !== $c])>{{ $c }}</a>
        @endforeach
    </div></nav>

    <section class="rounded-xl border border-line bg-white">
        <ul class="divide-y divide-line">
            @forelse ($notifications as $n)
                <li class="flex items-start gap-3 p-4 text-sm">
                    <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-brand-600' => ! $n->read_at, 'bg-line' => $n->read_at])></span>
                    <a href="{{ route('notifications.open', $n->id) }}" class="min-w-0 flex-1 hover:underline">
                        <div @class(['font-medium', 'text-muted' => $n->read_at])>{{ $n->data['title'] }}</div>
                        @if (! empty($n->data['body']))<div class="text-muted">{{ $n->data['body'] }}</div>@endif
                        <div class="mt-0.5 text-xs text-muted">{{ $n->created_at->translatedFormat('j M Y H.i') }}</div>
                    </a>
                    @unless ($n->read_at)<form method="POST" action="{{ route('notifications.read', $n->id) }}">@csrf<button class="min-h-10 rounded-lg border border-line px-3 text-xs">Tandai dibaca</button></form>@endunless
                </li>
            @empty
                <li class="p-10 text-center text-sm text-muted">{{ $cat ? 'Tidak ada notifikasi di kategori ini.' : 'Belum ada notifikasi.' }}</li>
            @endforelse
        </ul>
        <div class="p-3">{{ $notifications->links() }}</div>
    </section>
</div>
@endsection
