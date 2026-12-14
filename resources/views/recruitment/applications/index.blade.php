@extends('layouts.app')

@section('title', 'Pelamar')

@php
    $stages = \App\Modules\Recruitment\Models\Application::STAGES;
    $q = fn (array $over = []) => array_filter(array_merge($filters, $over), fn ($v) => $v !== null && $v !== '');
    $total = $counts->sum();
@endphp

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Pelamar</h1>
            <p class="text-muted">Berperingkat otomatis: lolos penyaring dulu, lalu skor tertinggi.</p>
        </div>
        @if ($canExport && $filters['job'])<a href="{{ route('recruitment.jobs.recommendation', $filters['job']) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium hover:bg-canvas">Paket Rekomendasi (PDF)</a>@endif
    </header>

    <x-section-tabs group="recruitment" active="recruitment.applications.index" />

    <form method="GET" class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-5" aria-label="Filter pelamar">
        <label class="flex flex-col gap-1.5 text-sm font-medium lg:col-span-2">Cari<input name="q" value="{{ $filters['q'] }}" placeholder="Nama, email, atau nomor HP" class="h-11 rounded-lg border border-line px-3 font-normal"></label>
        <label class="flex flex-col gap-1.5 text-sm font-medium">Lowongan
            <select name="job" class="h-11 rounded-lg border border-line bg-white px-3 font-normal"><option value="">Semua</option>@foreach ($jobs as $j)<option value="{{ $j->id }}" @selected((string) $filters['job'] === (string) $j->id)>{{ $j->title }}</option>@endforeach</select></label>
        <label class="flex flex-col gap-1.5 text-sm font-medium">Sumber
            <select name="source" class="h-11 rounded-lg border border-line bg-white px-3 font-normal"><option value="">Semua</option>@foreach (\App\Modules\Recruitment\Models\Application::SOURCES as $v => $l)<option value="{{ $v }}" @selected($filters['source'] === $v)>{{ $l }}</option>@endforeach</select></label>
        <label class="flex flex-col gap-1.5 text-sm font-medium">Penyaring
            <select name="screening" class="h-11 rounded-lg border border-line bg-white px-3 font-normal"><option value="">Semua</option><option value="passed" @selected($filters['screening'] === 'passed')>Lolos</option><option value="failed" @selected($filters['screening'] === 'failed')>Tidak lolos</option><option value="unreadable" @selected($filters['screening'] === 'unreadable')>CV perlu cek manual</option></select></label>
        <input type="hidden" name="stage" value="{{ $filters['stage'] }}">
        <div class="flex gap-2 sm:col-span-2 lg:col-span-5"><button class="min-h-11 rounded-lg bg-brand-900 px-5 text-sm font-semibold text-white">Terapkan</button><a href="{{ route('recruitment.applications.index') }}" class="flex min-h-11 items-center px-3 text-sm underline">Reset</a></div>
    </form>

    <nav class="flex flex-wrap gap-2" aria-label="Tahap">
        <a href="{{ route('recruitment.applications.index', $q(['stage' => null])) }}" @class(['flex min-h-10 items-center gap-1.5 rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => ! $filters['stage'], 'border-line bg-white' => $filters['stage']])>Semua <span class="tabular-nums opacity-70">{{ $total }}</span></a>
        @foreach ($stages as $value => $label)
            <a href="{{ route('recruitment.applications.index', $q(['stage' => $value])) }}" @class(['flex min-h-10 items-center gap-1.5 rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $filters['stage'] === $value, 'border-line bg-white' => $filters['stage'] !== $value])>{{ $label }} <span class="tabular-nums opacity-70">{{ $counts[$value] ?? 0 }}</span></a>
        @endforeach
    </nav>

    <form method="POST" action="{{ route('recruitment.applications.bulk') }}" class="flex flex-col gap-3">
        @csrf
        @if ($canUpdate)
            <div class="flex flex-wrap items-center gap-3 rounded-xl border border-line bg-white p-3 text-sm">
                <span class="font-medium">Aksi untuk yang dipilih:</span>
                <select name="stage" aria-label="Pindah ke tahap" class="h-10 rounded-lg border border-line bg-white px-3">@foreach ($stages as $value => $label)<option value="{{ $value }}">Pindah ke {{ $label }}</option>@endforeach</select>
                <label class="flex min-h-10 items-center gap-2"><input type="checkbox" name="notify" value="1" class="size-5 rounded border-line text-brand-600"> Kirim email (untuk Ditolak dan Interview)</label>
                <button class="min-h-10 rounded-lg bg-brand-900 px-4 font-semibold text-white">Terapkan</button>
            </div>
            @error('ids')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        @endif

        <div class="overflow-x-auto rounded-xl border border-line bg-white">
            <table class="w-full min-w-[860px] text-sm">
                <thead><tr class="border-b border-line text-left text-xs uppercase tracking-wide text-muted">
                    @if ($canUpdate)<th class="w-10 p-3"><span class="sr-only">Pilih</span></th>@endif
                    <th class="p-3">No.</th><th class="p-3">Pelamar</th><th class="p-3">Lowongan</th><th class="p-3">Skor</th><th class="p-3">Penyaring</th><th class="p-3">Sumber</th><th class="p-3">Tahap</th><th class="p-3">Melamar</th>
                </tr></thead>
                <tbody>
                @forelse ($applications as $a)
                    <tr class="border-b border-line last:border-0">
                        @if ($canUpdate)<td class="p-3"><input type="checkbox" name="ids[]" value="{{ $a->id }}" aria-label="Pilih {{ $a->candidate->name }}" class="size-5 rounded border-line text-brand-600"></td>@endif
                        <td class="p-3 tabular-nums text-muted">{{ $applications->firstItem() + $loop->index }}</td>
                        <td class="p-3"><a href="{{ route('recruitment.applications.show', $a) }}" @class(['font-semibold hover:underline', 'text-brand-700' => ! $a->candidate->isErased(), 'text-muted italic' => $a->candidate->isErased()])>{{ $a->candidate->name }}</a>
                            <div class="text-xs text-muted">{{ $a->candidate->email ?? '—' }}@if ($a->candidate->phone_e164) · {{ $a->candidate->phone_e164 }}@endif</div></td>
                        <td class="p-3 text-xs">{{ $a->job->title }}</td>
                        <td class="p-3">@if ($a->score !== null)<div class="flex items-center gap-2"><span class="font-mono font-semibold tabular-nums">{{ $a->score }}</span><span class="h-1.5 w-14 rounded bg-canvas"><span class="block h-1.5 rounded bg-brand-500" style="width: {{ $a->score }}%"></span></span></div>@else<span class="text-muted">—</span>@endif</td>
                        <td class="p-3">
                            @if ($a->knockout_failed)<span class="rounded-md bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700" title="{{ implode('; ', $a->knockout_reasons ?? []) }}">Tidak lolos</span>
                            @elseif ($a->score_breakdown && ($a->score_breakdown['mode'] ?? null) !== 'off')<span class="rounded-md bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-800">Lolos</span>
                            @else<span class="text-muted">—</span>@endif
                            @if ($a->candidate->cv_unreadable)<span class="ml-1 rounded-md bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800" title="CV tidak terbaca otomatis (mungkin hasil scan)">Cek CV</span>@endif
                        </td>
                        <td class="p-3 text-xs">{{ \App\Modules\Recruitment\Models\Application::SOURCES[$a->source] ?? $a->source }}</td>
                        <td class="p-3"><x-recruit-stage :stage="$a->stage" /></td>
                        <td class="p-3 text-xs text-muted">{{ $a->applied_at->translatedFormat('j M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $canUpdate ? 9 : 8 }}" class="p-8 text-center text-muted">Belum ada pelamar untuk filter ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>
    {{ $applications->links() }}
</div>
@endsection
