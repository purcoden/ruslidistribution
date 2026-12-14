@props(['status'])
@php($map = ['open' => ['Baru', 'bg-amber-100 text-amber-900'], 'in_progress' => ['Dikerjakan', 'bg-brand-50 text-brand-700'], 'blocked' => ['Terkendala', 'bg-red-100 text-red-800'], 'resolved' => ['Selesai', 'bg-green-100 text-green-800'], 'cancelled' => ['Dibatalkan', 'bg-canvas text-muted']][$status] ?? [$status, 'bg-canvas'])
<span class="rounded px-2 py-0.5 text-xs font-semibold {{ $map[1] }}">{{ $map[0] }}</span>
