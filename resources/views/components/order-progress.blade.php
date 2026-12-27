{{-- Same picture and steps as resources/shared/OrderProgress.tsx --}}
@props(['progress'])
@php
    $when = fn (string $iso) => \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->format('j M, g:i a');
@endphp
<div {{ $attributes->class('op') }}>
    <div class="op-top">
        <div class="op-scene">{!! file_get_contents(resource_path("shared/order-progress/{$progress['scene']}.svg")) !!}</div>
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
