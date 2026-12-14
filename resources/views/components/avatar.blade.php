@props(['name' => '', 'size' => 'md'])
@php
    $palette = ['bg-brand-100 text-brand-700', 'bg-emerald-100 text-emerald-800', 'bg-amber-100 text-amber-800', 'bg-rose-100 text-rose-800', 'bg-violet-100 text-violet-800', 'bg-sky-100 text-sky-800'];
    $initials = collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: '?';
    $tone = $palette[crc32(mb_strtolower((string) $name)) % count($palette)];
    $box = ['sm' => 'size-8 text-[11px]', 'md' => 'size-10 text-[13px]', 'lg' => 'size-12 text-sm'][$size] ?? 'size-10 text-[13px]';
@endphp
<span {{ $attributes->merge(['class' => "inline-flex shrink-0 items-center justify-center rounded-full font-bold {$box} {$tone}"]) }} aria-hidden="true">{{ $initials }}</span>
