@props(['href' => null, 'danger' => false])
@php($classes = ['flex min-h-14 w-full items-center justify-center px-4 text-base active:bg-canvas', 'text-red-600' => $danger, 'text-brand-600' => ! $danger])
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="submit" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
