@extends('layouts.app')

@section('title', 'Lowongan')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Rekrutmen</h1>
            <p class="text-muted">Lowongan, pelamar, dan seleksi. Keputusan akhir management dicatat HRD setelah diputuskan di luar aplikasi.</p>
        </div>
        @if ($canCreate)<a href="{{ route('recruitment.jobs.create') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700">+ Lowongan baru</a>@endif
    </header>

    <x-section-tabs group="recruitment" active="recruitment.jobs.index" />

    <section class="rounded-xl border border-line bg-white p-4 text-sm" aria-label="Halaman karier">
        <span class="text-muted">Halaman karier publik perusahaan ini:</span>
        <a href="{{ $careerUrl }}" target="_blank" rel="noopener" class="ml-1 break-all font-mono text-brand-700 underline">{{ $careerUrl }}</a>
        <p class="mt-1 text-xs text-muted">Pasang tautan lowongan ini di iklan Jobstreet (Lamar via website) agar semua pelamar masuk satu tempat.</p>
    </section>

    <nav class="flex flex-wrap gap-2" aria-label="Filter status">
        @foreach (['' => 'Semua'] + \App\Modules\Recruitment\Models\JobPosting::STATUSES as $value => $label)
            <a href="{{ route('recruitment.jobs.index', array_filter(['status' => $value])) }}" @class(['flex min-h-10 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => (string) $status === (string) $value, 'border-line bg-white' => (string) $status !== (string) $value])>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="overflow-x-auto rounded-xl border border-line bg-white">
        <table class="w-full min-w-[760px] text-sm">
            <thead><tr class="border-b border-line text-left text-xs uppercase tracking-wide text-muted">
                <th class="p-3">No.</th><th class="p-3">Lowongan</th><th class="p-3">Status</th><th class="p-3 text-right">Pelamar</th><th class="p-3 text-right">Baru</th><th class="p-3 text-right">Shortlist</th><th class="p-3">Penutupan</th><th class="p-3"></th>
            </tr></thead>
            <tbody>
            @forelse ($jobs as $job)
                <tr class="border-b border-line last:border-0">
                    <td class="p-3 tabular-nums text-muted">{{ $jobs->firstItem() + $loop->index }}</td>
                    <td class="p-3"><a href="{{ route('recruitment.jobs.edit', $job) }}" class="font-semibold text-brand-700 hover:underline">{{ $job->title }}</a>
                        <div class="text-xs text-muted">{{ \App\Modules\Recruitment\Models\JobPosting::TYPES[$job->employment_type] ?? $job->employment_type }}@if ($job->location) · {{ $job->location }}@endif @if ($job->branch) · {{ $job->branch->name }}@endif</div></td>
                    <td class="p-3"><span @class(['rounded-md px-2 py-0.5 text-xs font-semibold', 'bg-green-100 text-green-800' => $job->status === 'open', 'bg-canvas text-ink' => $job->status === 'draft', 'bg-red-50 text-red-700' => $job->status === 'closed'])>{{ \App\Modules\Recruitment\Models\JobPosting::STATUSES[$job->status] }}</span></td>
                    <td class="p-3 text-right tabular-nums">{{ $job->applications_count }}</td>
                    <td class="p-3 text-right tabular-nums">{{ $job->new_count }}</td>
                    <td class="p-3 text-right tabular-nums">{{ $job->shortlisted_count }}</td>
                    <td class="p-3 text-xs text-muted">{{ $job->closes_on?->translatedFormat('j M Y') ?? '—' }}</td>
                    <td class="p-3 text-right"><a href="{{ route('recruitment.applications.index', ['job' => $job->id]) }}" class="inline-flex min-h-9 items-center rounded-lg border border-line px-3 text-xs font-medium hover:bg-canvas">Lihat pelamar</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="p-8 text-center text-muted">Belum ada lowongan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $jobs->links() }}
</div>
@endsection
