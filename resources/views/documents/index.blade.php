@extends('layouts.app')

@section('title', 'Dokumen customer')

@section('content')
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header><h1 class="text-2xl font-bold tracking-tight">Dokumen customer</h1><p class="text-muted">Unggah dari halaman customer. Di sini Anda mencari dan memantau masa berlaku.</p></header>

    <x-section-tabs group="customers" active="documents.index" />

    <form method="GET" class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-field name="q" label="Cari" :value="$filters['q']" placeholder="Judul atau nama customer" />
        <x-select name="category" label="Jenis" placeholder="Semua" :options="$categories" :value="$filters['category']" />
        <x-select name="expiry" label="Masa berlaku" placeholder="Semua" :options="['soon' => 'Berakhir ≤ 30 hari', 'expired' => 'Sudah kedaluwarsa']" :value="$filters['expiry']" />
        <div class="flex items-end"><button class="min-h-11 w-full rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Terapkan</button></div>
    </form>

    <section class="rounded-xl border border-line bg-white">
        <ul class="divide-y divide-line">
            @forelse ($documents as $doc)
                <li class="flex flex-wrap items-center gap-3 p-4 text-sm">
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ $doc->title }} <span class="rounded bg-canvas px-2 py-0.5 text-xs font-normal">{{ $doc->categoryLabel() }}</span></div>
                        <div class="text-muted"><a class="hover:underline" href="{{ route('customers.show', $doc->customer) }}#dokumen">{{ $doc->customer->name }}</a> · {{ $doc->uploader?->name }} · {{ number_format($doc->size / 1024, 0, ',', '.') }} KB · {{ $doc->created_at->translatedFormat('j M Y') }}</div>
                    </div>
                    @if ($doc->expires_on)
                        <span @class(['rounded px-2 py-0.5 text-xs font-semibold', 'bg-red-100 text-red-800' => $doc->isExpired(), 'bg-amber-100 text-amber-900' => ! $doc->isExpired() && $doc->expires_on->lte(now()->addDays(30)), 'bg-canvas text-muted' => $doc->expires_on->gt(now()->addDays(30))])>{{ $doc->isExpired() ? 'Kedaluwarsa ' : 'Berlaku s.d. ' }}{{ $doc->expires_on->translatedFormat('j M Y') }}</span>
                    @endif
                    <a href="{{ route('documents.download', $doc) }}" class="flex min-h-11 items-center rounded-lg border border-line px-3 font-medium">Unduh</a>
                </li>
            @empty
                <li class="p-10 text-center text-sm text-muted">Tidak ada dokumen.</li>
            @endforelse
        </ul>
        <div class="p-3">{{ $documents->links() }}</div>
    </section>
</div>
@endsection
