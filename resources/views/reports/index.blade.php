@extends('layouts.app')

@section('title', 'Laporan')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header><h1 class="text-2xl font-bold tracking-tight">Laporan</h1><p class="text-muted">Ekspor data ke file yang bisa dibuka di Excel. Isinya mengikuti cakupan data Anda.</p></header>

    <x-section-tabs group="analysis" active="reports.index" />

    <section class="rounded-xl border border-line bg-white p-5">
        @if ($canExport)
            <div x-data="{ from: '{{ $from }}', to: '{{ $to }}' }">
                <div class="flex flex-wrap gap-3">
                    <x-field name="from" label="Dari" type="date" x-model="from" :value="$from" />
                    <x-field name="to" label="Sampai" type="date" x-model="to" :value="$to" />
                </div>
                <ul class="mt-4 flex flex-col divide-y divide-line">
                    @foreach ($reports as $key => $label)
                        <li class="flex items-center justify-between gap-3 py-3"><span class="font-medium">{{ $label }}</span>
                            <a :href="'{{ url('/reports/'.$key.'/export') }}?from=' + from + '&to=' + to" class="flex min-h-11 items-center rounded-lg border border-line px-4 text-sm font-medium">Unduh Excel</a></li>
                    @endforeach
                </ul>
            </div>
        @else
            <p class="text-sm text-muted">Role Anda boleh melihat laporan tetapi tidak mengunduhnya.</p>
        @endif
    </section>
</div>
@endsection
