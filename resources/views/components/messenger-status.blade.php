@props(['status'])
@php($map = ['requested' => ['Menunggu penugasan', 'bg-amber-100 text-amber-900'], 'assigned' => ['Ditugaskan', 'bg-blue-100 text-blue-900'], 'in_progress' => ['Berjalan', 'bg-brand-50 text-brand-700'], 'completed' => ['Selesai', 'bg-green-100 text-green-800'], 'postponed' => ['Dijadwalkan ulang', 'bg-canvas text-muted'], 'cancelled' => ['Dibatalkan', 'bg-red-100 text-red-800']][$status] ?? [$status, 'bg-canvas'])
<span class="rounded px-2 py-0.5 text-xs font-semibold {{ $map[1] }}">{{ $map[0] }}</span>
