@extends('layouts.app')

@section('title', 'Pengajuan lokasi customer')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <a href="{{ route('visits.index') }}" class="text-sm text-muted underline">← Kunjungan</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Pengajuan lokasi customer</h1>
        <p class="text-muted">Titik ini menjadi acuan radius check-in. Setujui hanya bila sales memang berada di lokasi customer.</p>
    </header>

    <section class="rounded-xl border border-line bg-white">
        <ul class="divide-y divide-line">
            @forelse ($corrections as $correction)
                <li class="flex flex-wrap items-center gap-3 p-4 text-sm">
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold"><a class="hover:underline" href="{{ route('customers.show', $correction->customer) }}">{{ $correction->customer->name }}</a></div>
                        <div class="text-muted">Diajukan {{ $correction->requester->name }} · {{ $correction->created_at->diffForHumans() }}</div>
                        <div class="font-mono text-xs">{{ $correction->customer->lat !== null ? 'Sekarang '.$correction->customer->lat.', '.$correction->customer->lng.' → ' : 'Belum ada titik → ' }}{{ $correction->lat }}, {{ $correction->lng }}
                            · <a class="underline" target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps?q={{ $correction->lat }},{{ $correction->lng }}">Lihat peta</a></div>
                        @if ($correction->note)<div class="text-muted">“{{ $correction->note }}”</div>@endif
                    </div>
                    @can('decide', $correction)
                        <form method="POST" action="{{ route('corrections.update', $correction) }}" class="flex gap-2">
                            @csrf @method('PATCH')
                            <button name="decision" value="reject" class="min-h-11 rounded-lg border border-line px-4 font-medium">Tolak</button>
                            <button name="decision" value="approve" class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Setujui</button>
                        </form>
                    @else
                        <span class="text-xs text-muted">Tidak bisa Anda putuskan</span>
                    @endcan
                </li>
            @empty
                <li class="p-10 text-center text-sm text-muted">Tidak ada pengajuan yang menunggu.</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
