@props(['value', 'target'])
@php($pct = $target > 0 ? min(100, round($value / $target * 100)) : null)
@if ($target > 0)
    <div class="mt-2 h-2 overflow-hidden rounded-full bg-canvas" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
        <div @class(['h-full rounded-full', 'bg-brand-600' => $pct >= 100, 'bg-brand-500' => $pct >= 60 && $pct < 100, 'bg-amber-500' => $pct < 60]) style="width: {{ $pct }}%"></div>
    </div>
    <div class="mt-1 text-xs text-muted">{{ round($value / $target * 100) }}% dari target</div>
@else
    <div class="mt-2 text-xs text-muted">Belum ada target</div>
@endif
