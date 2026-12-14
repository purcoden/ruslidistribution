@extends('layouts.app')

@section('title', 'Kunjungan Lapangan')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Kunjungan Lapangan</h1>
            <p class="text-muted">{{ now()->translatedFormat('l, j F Y') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($pendingCorrections > 0)
                <a href="{{ route('corrections.index') }}" class="flex min-h-11 items-center rounded-lg border border-amber-300 bg-amber-50 px-4 text-sm font-medium text-amber-900">{{ $pendingCorrections }} pengajuan lokasi</a>
            @endif
            @if ($canCreate)
                <a href="{{ route('visits.create') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Jadwalkan kunjungan</a>
            @endif
        </div>
    </header>


    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan kunjungan">
        @foreach ([['Hari ini', $kpi['today'], ''], ['Selesai bulan ini', $kpi['month_done'], ''], ['Sedang berlangsung', $kpi['in_progress'], ''], ['Menunggu review', $kpi['flagged'], $kpi['flagged'] > 0 ? 'text-amber-700' : '']] as [$label, $value, $tone])
            <div class="rounded-xl border border-line bg-white p-4">
                <div class="text-xs text-muted">{{ $label }}</div>
                <div class="mt-1 text-2xl font-bold tabular-nums {{ $tone }}">{{ $value }}</div>
            </div>
        @endforeach
    </section>

    <nav class="flex flex-wrap gap-2" aria-label="Kelompok kunjungan">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('visits.index', ['tab' => $key]) }}"
               @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $tab === $key, 'border-line bg-white' => $tab !== $key])
               @if ($tab === $key) aria-current="page" @endif>{{ $label }}@isset($counts[$key]) · {{ $counts[$key] }}@endisset</a>
        @endforeach
    </nav>

    @if ($tab === 'calendar')
        @include('visits.partials.calendar')
    @elseif ($tab === 'report')
        @include('visits.partials.report')
    @elseif ($tab === 'plan')
        @include('visits.partials.plan')
    @else
    <div class="grid gap-5 lg:grid-cols-5">
        <section class="rounded-xl border border-line bg-white lg:col-span-3">
            <ul class="divide-y divide-line">
                @forelse ($visits as $visit)
                    <li>
                        <a href="{{ route('visits.show', $visit) }}" class="flex items-start gap-3 p-4 hover:bg-canvas lg:hidden">
                            <div class="w-16 shrink-0 font-mono text-xs text-muted">
                                <div class="text-sm font-semibold text-ink">{{ $visit->scheduled_at->format('H.i') }}</div>
                                {{ $visit->scheduled_at->translatedFormat('j M') }}
                            </div>
                            <div class="min-w-0 flex-1 text-sm">
                                <div class="font-semibold">{{ $visit->customer->name }}</div>
                                <div class="text-muted">{{ $visit->purpose }} · {{ $visit->user->name }}</div>
                                <div class="mt-1 flex flex-wrap gap-2">
                                    <x-visit-badges :visit="$visit" />
                                    @if ($visit->flags_count > 0)<span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">{{ $visit->flags_count }} temuan</span>@endif
                                </div>
                            </div>
                        </a>
                    <a href="{{ route('visits.index', array_filter(['tab' => $tab, 'v' => $visit->id])) }}" class="flex items-start gap-3 p-4 hover:bg-canvas hidden lg:flex">
                            <div class="w-16 shrink-0 font-mono text-xs text-muted">
                                <div class="text-sm font-semibold text-ink">{{ $visit->scheduled_at->format('H.i') }}</div>
                                {{ $visit->scheduled_at->translatedFormat('j M') }}
                            </div>
                            <div class="min-w-0 flex-1 text-sm">
                                <div class="font-semibold">{{ $visit->customer->name }}</div>
                                <div class="text-muted">{{ $visit->purpose }} · {{ $visit->user->name }}</div>
                                <div class="mt-1 flex flex-wrap gap-2">
                                    <x-visit-badges :visit="$visit" />
                                    @if ($visit->flags_count > 0)<span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">{{ $visit->flags_count }} temuan</span>@endif
                                </div>
                            </div>
                        </a>
                    </li>
                @empty
                    <li class="p-10 text-center text-sm text-muted">Tidak ada kunjungan di kelompok ini.</li>
                @endforelse
            </ul>
        </section>
        <aside class="hidden lg:col-span-2 lg:block" aria-label="Detail kunjungan">
            @if (! $selected)
                <section class="rounded-xl border border-line bg-white p-6 text-sm text-muted">Pilih kunjungan di sebelah kiri untuk melihat ringkasannya.</section>
            @else
                <section class="flex flex-col gap-4 rounded-xl border border-line bg-white p-5">
                    <div>
                        <h2 class="text-lg font-semibold">{{ $selected->customer->name }}</h2>
                        <p class="text-sm text-muted">{{ $selected->purpose }} · {{ $selected->scheduled_at->translatedFormat('l, j F Y H.i') }}</p>
                        <div class="mt-2 flex flex-wrap gap-2"><x-visit-badges :visit="$selected" /></div>
                    </div>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-muted">Sales</dt><dd>{{ $selected->user->name }}</dd></div>
                        <div><dt class="text-muted">Kota</dt><dd>{{ $selected->customer->city ?? '—' }}</dd></div>
                        <div><dt class="text-muted">Check-in</dt><dd>{{ $selected->checked_in_at?->translatedFormat('j M H.i') ?? '—' }}</dd></div>
                        <div><dt class="text-muted">Check-out</dt><dd>{{ $selected->checked_out_at?->translatedFormat('j M H.i') ?? '—' }}</dd></div>
                    </dl>
                    @if ($selected->flags->isNotEmpty())
                        <ul class="flex flex-col gap-1.5 text-sm">@foreach ($selected->flags as $flag)<li><span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">{{ $flag->rule->label() }}</span> <span class="text-muted">{{ $flag->detail }}</span></li>@endforeach</ul>
                    @endif
                    @if ($selected->report)
                        <div class="rounded-lg bg-canvas p-3 text-sm"><div class="text-xs font-semibold text-muted">Laporan · {{ $selected->report->outcome->label() }}</div><p class="mt-1 line-clamp-4 whitespace-pre-line">{{ $selected->report->summary }}</p></div>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        @if ($canPerform && $selected->canCheckIn())<a href="{{ route('visits.check-in', $selected) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Check-in</a>
                        @elseif ($canPerform && $selected->canCheckOut())<a href="{{ route('visits.check-out', $selected) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Check-out &amp; laporan</a>@endif
                        <a href="{{ route('visits.show', $selected) }}" class="flex min-h-11 items-center rounded-lg border border-line px-4 text-sm font-medium">Buka detail lengkap</a>
                    </div>
                </section>
            @endif
        </aside>
    </div>
    @endif
</div>
@endsection
