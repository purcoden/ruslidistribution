{{-- Same picture and steps as resources/shared/OrderProgress.tsx --}}
@props(['progress', 'photos' => []])
@php
    $when = fn (string $iso) => \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->format('j M, g:i a');
@endphp
<div {{ $attributes->class('op') }} x-data="orderPicture(@js($photos))" :data-paused="paused">
    <div class="op-top">
        <div class="op-scene">
            <div x-ref="picture">{!! file_get_contents(resource_path("shared/order-progress/{$progress['scene']}.svg")) !!}</div>
            <button type="button" class="op-pause" x-on:click="toggle()" :aria-label="paused ? 'Play the picture' : 'Pause the picture'" aria-label="Pause the picture">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path :d="paused ? 'M8 5v14l11-7z' : 'M7 5h4v14H7zM13 5h4v14h-4z'" d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>
            </button>
        </div>
        <div>
            <p class="op-title">{{ $progress['label'] }}</p>
            <p class="op-text">The customer reads: “{{ $progress['title'] }}. {{ $progress['text'] }}”</p>
            @isset($slot){{ $slot }}@endisset
        </div>
    </div>
    <ol class="op-steps" aria-label="Order progress">
        @foreach ($progress['steps'] as $step)
            <li class="op-step" data-state="{{ $step['state'] }}" @if ($step['state'] === 'current') aria-current="step" @endif>
                <span class="op-dot" aria-hidden="true">
                    @if ($step['state'] === 'done')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.500l4.500 4.500L19 7.500"/></svg>@endif
                </span>
                <span class="op-name">{{ $step['label'] }}@if ($step['state'] === 'done')<span class="sr-only"> (done)</span>@endif</span>
                @if ($step['at'])<time class="op-time" datetime="{{ $step['at'] }}">{{ $when($step['at']) }}</time>@endif
            </li>
        @endforeach
    </ol>
</div>
