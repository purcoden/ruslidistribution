@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'placeholder' => null, 'inputmode' => null, 'min' => null, 'max' => null, 'step' => null])
<div {{ $attributes->only('class')->merge(['class' => 'flex flex-col gap-1.5']) }}>
    <label for="{{ $name }}" class="text-sm font-medium">
        {{ $label }}@if ($required)<span class="text-red-600" aria-hidden="true"> *</span>@endif
    </label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $value) }}"
           @if ($required) required @endif
           @if ($placeholder) placeholder="{{ $placeholder }}" @endif
           @if ($inputmode) inputmode="{{ $inputmode }}" @endif
           @if ($min !== null) min="{{ $min }}" @endif
           @if ($max !== null) max="{{ $max }}" @endif
           @if ($step !== null) step="{{ $step }}" @endif
           @if ($hint) aria-describedby="{{ $name }}-hint" @endif
           {{ $attributes->except('class') }}
           class="h-11 rounded-lg border bg-white px-3 text-base @error($name) border-red-500 @else border-line @enderror focus:border-brand-600 focus:ring-0">
    @if ($hint)
        <p id="{{ $name }}-hint" class="text-xs text-muted">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="text-sm text-red-600" role="alert">{{ $message }}</p>
    @enderror
</div>
