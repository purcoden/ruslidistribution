@props(['event'])
<span @class([
    'inline-flex items-center gap-1.5 whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-semibold',
    'bg-emerald-50 text-emerald-800' => $event->tone() === 'success',
    'bg-red-50 text-red-700' => $event->tone() === 'danger',
    'bg-amber-50 text-amber-800' => $event->tone() === 'warning',
    'bg-canvas text-ink/70' => $event->tone() === 'neutral',
])><span @class(['size-1.5 rounded-full', 'bg-emerald-500' => $event->tone() === 'success', 'bg-red-500' => $event->tone() === 'danger', 'bg-amber-500' => $event->tone() === 'warning', 'bg-ink/40' => $event->tone() === 'neutral'])></span>{{ $event->label() }}</span>
