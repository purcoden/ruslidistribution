@props(['status'])
@php($v = $status->value)
<span @class(['rounded px-2 py-0.5 text-xs font-semibold',
    'bg-canvas text-ink' => $v === 'draft',
    'bg-amber-100 text-amber-900' => $v === 'pending_approval',
    'bg-sky-100 text-sky-900' => in_array($v, ['approved', 'sent']),
    'bg-brand-50 text-brand-700' => $v === 'accepted',
    'bg-red-100 text-red-800' => $v === 'rejected',
    'bg-canvas text-muted' => $v === 'expired'])>{{ $status->label() }}</span>
