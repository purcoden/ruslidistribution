@extends('layouts.app')

@section('title', 'Customer Retention')

@section('content')
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Customer Retention</h1>
        <p class="text-muted">Task retensi juga dibuat otomatis tiap pagi untuk customer di bawah ini yang punya owner.</p>
    </header>

    <x-section-tabs group="analysis" active="retention.index" />

    @foreach ([['Kontrak berakhir ≤ '.$contractDays.' hari', $contracts, 'contract'], ['Tidak order > '.$dormantDays.' hari', $dormant, 'dormant']] as [$title, $list, $kind])
        <section class="rounded-xl border border-line bg-white">
            <h2 class="border-b border-line p-4 font-semibold">{{ $title }} <span class="font-normal text-muted">· {{ $list->count() }}</span></h2>
            <ul class="divide-y divide-line">
                @forelse ($list as $c)
                    <li class="flex flex-wrap items-center gap-3 p-4 text-sm">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('customers.show', $c) }}" class="font-semibold hover:underline">{{ $c->name }}</a>
                            <div class="text-muted">{{ $c->owner?->name ?? 'Tanpa owner' }} ·
                                @if ($kind === 'contract') kontrak sampai {{ $c->contract_ends_on->translatedFormat('j M Y') }} ({{ (int) now()->startOfDay()->diffInDays($c->contract_ends_on, false) }} hari lagi)
                                @else order terakhir {{ $c->last_order_on->translatedFormat('j M Y') }} ({{ (int) $c->last_order_on->diffInDays(now()) }} hari lalu) @endif</div>
                        </div>
                        @if ($canAct)
                            <form method="POST" action="{{ route('retention.task', $c) }}">@csrf<button class="min-h-11 rounded-lg border border-line px-3 text-sm font-medium">Buat task follow-up</button></form>
                        @endif
                    </li>
                @empty
                    <li class="p-8 text-center text-sm text-muted">Tidak ada customer.</li>
                @endforelse
            </ul>
        </section>
    @endforeach
</div>
@endsection
