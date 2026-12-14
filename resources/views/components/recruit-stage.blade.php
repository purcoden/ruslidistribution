@props(['stage'])
@php
    $label = \App\Modules\Recruitment\Models\Application::STAGES[$stage] ?? $stage;
    $tone = match ($stage) {
        'screening' => 'bg-sky-50 text-sky-800',
        'shortlisted' => 'bg-brand-50 text-brand-700',
        'interview' => 'bg-amber-50 text-amber-800',
        'offer' => 'bg-violet-50 text-violet-800',
        'hired' => 'bg-green-100 text-green-800',
        'rejected' => 'bg-red-50 text-red-700',
        default => 'bg-canvas text-ink',
    };
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold '.$tone]) }}>{{ $label }}</span>
