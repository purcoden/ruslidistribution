@props(['visit'])
@php
    $status = $visit->status->value;
    $approval = $visit->approval->value;
    $review = $visit->review->value;
@endphp
<span @class(['rounded px-2 py-0.5 text-xs font-semibold', 'bg-canvas text-ink' => $status === 'planned', 'bg-sky-100 text-sky-900' => $status === 'in_progress', 'bg-brand-50 text-brand-700' => $status === 'done', 'bg-canvas text-muted' => $status === 'cancelled'])>{{ $visit->status->label() }}</span>
@if ($approval !== 'approved')
    <span @class(['rounded px-2 py-0.5 text-xs font-semibold', 'bg-amber-100 text-amber-900' => $approval === 'pending', 'bg-red-100 text-red-800' => $approval === 'rejected'])>{{ $visit->approval->label() }}</span>
@endif
@if ($review !== 'none')
    <span @class(['rounded px-2 py-0.5 text-xs font-semibold', 'bg-amber-100 text-amber-900' => $review === 'pending', 'bg-brand-50 text-brand-700' => $review === 'validated', 'bg-red-100 text-red-800' => $review === 'rejected'])>{{ $visit->review->label() }}</span>
@endif
