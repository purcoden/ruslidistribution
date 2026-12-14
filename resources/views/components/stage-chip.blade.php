@props(['stage'])
@php
    $classes = match ($stage->value) {
        'won' => 'bg-green-100 text-green-800',
        'lost' => 'bg-gray-100 text-gray-700',
        'quotation_sent', 'negotiation' => 'bg-amber-100 text-amber-800',
        'visit_scheduled' => 'bg-brand-50 text-brand-700',
        default => 'bg-blue-50 text-blue-800',
    };
@endphp
<span {{ $attributes->merge(['class' => "inline-flex rounded-md px-2 py-0.5 text-xs font-semibold {$classes}"]) }}>{{ $stage->label() }}</span>
