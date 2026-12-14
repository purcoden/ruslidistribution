@extends('layouts.public')

@section('title', 'Lowongan')

@section('content')
<h1 class="text-2xl font-bold tracking-tight">Bergabung bersama kami</h1>
<p class="mt-1 text-muted">Lowongan yang sedang dibuka di {{ $company->name }}.</p>

<div class="mt-6 flex flex-col gap-3">
    @forelse ($jobs as $job)
        <a href="{{ route('careers.show', [$company->code, $job->slug]) }}" class="rounded-xl border border-line bg-white p-5 transition-colors hover:border-brand-600">
            <h2 class="font-semibold text-brand-700">{{ $job->title }}</h2>
            <p class="mt-1 text-sm text-muted">{{ \App\Modules\Recruitment\Models\JobPosting::TYPES[$job->employment_type] ?? '' }}@if ($job->location) · {{ $job->location }}@endif @if ($job->branch) · {{ $job->branch->name }}@endif</p>
            @if ($job->closes_on)<p class="mt-1 text-xs text-muted">Ditutup {{ $job->closes_on->translatedFormat('j F Y') }}</p>@endif
        </a>
    @empty
        <div class="rounded-xl border border-dashed border-line bg-white p-8 text-center text-muted">Belum ada lowongan yang dibuka saat ini. Silakan cek kembali nanti.</div>
    @endforelse
</div>
@endsection
