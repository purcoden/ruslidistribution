@props(['event'])
<x-status :tone="$event->tone()" {{ $attributes }}>{{ $event->label() }}</x-status>
