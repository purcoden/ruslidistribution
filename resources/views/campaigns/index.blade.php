@extends('layouts.app')

@section('title', 'Campaign')

@section('content')
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Campaign &amp; Blast</h1>
            <p class="text-muted">Email dan WhatsApp ke PIC customer</p>
        </div>
        @if ($canCreate)
            <div class="flex gap-2">
                <a href="{{ route('campaigns.create', ['channel' => 'email']) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Email</a>
                <a href="{{ route('campaigns.create', ['channel' => 'whatsapp']) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold">+ WhatsApp</a>
            </div>
        @endif
    </header>

    <nav class="flex flex-wrap gap-2" aria-label="Status campaign">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('campaigns.index', ['tab' => $key]) }}"
               @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $tab === $key, 'border-line bg-white' => $tab !== $key])
               @if ($tab === $key) aria-current="page" @endif>{{ $label }} · {{ $counts[$key] }}</a>
        @endforeach
    </nav>

    <section class="rounded-xl border border-line bg-white">
        <ul class="divide-y divide-line">
            @forelse ($campaigns as $campaign)
                <li>
                    <a href="{{ route('campaigns.show', $campaign) }}" class="flex items-start gap-3 p-4 hover:bg-canvas">
                        <div class="min-w-0 flex-1 text-sm">
                            <div class="font-semibold">{{ $campaign->name }}</div>
                            <div class="text-muted">{{ $campaign->channel->label() }} · {{ $campaign->owner->name }} · {{ $campaign->recipients_count }} penerima</div>
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <x-campaign-badge :status="$campaign->status" />
                                @if ($campaign->scheduled_at)<span class="text-xs text-muted">{{ $campaign->scheduled_at->translatedFormat('j M Y H.i') }}</span>@endif
                            </div>
                        </div>
                    </a>
                </li>
            @empty
                <li class="p-10 text-center text-sm text-muted">Belum ada campaign di kelompok ini.</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
