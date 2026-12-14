@props(['status'])
@php($v = $status->value)
<span @class(['rounded px-2 py-0.5 text-xs font-semibold',
    'bg-canvas text-ink' => $v === 'draft',
    'bg-amber-100 text-amber-900' => in_array($v, ['pending_approval', 'paused']),
    'bg-sky-100 text-sky-900' => in_array($v, ['scheduled', 'sending']),
    'bg-brand-50 text-brand-700' => $v === 'completed',
    'bg-canvas text-muted' => $v === 'cancelled'])>{{ $status->label() }}</span>
