@props(['name', 'label', 'options' => [], 'value' => null, 'required' => false, 'placeholder' => null, 'hint' => null])
<div {{ $attributes->only('class')->merge(['class' => 'flex flex-col gap-1.5']) }}>
    <label for="{{ $name }}" class="text-sm font-medium">
        {{ $label }}@if ($required)<span class="text-red-600" aria-hidden="true"> *</span>@endif
    </label>
    <select id="{{ $name }}" name="{{ $name }}" @if ($required) required @endif {{ $attributes->except('class') }}
            class="h-11 rounded-lg border bg-white px-3 text-base @error($name) border-red-500 @else border-line @enderror focus:border-brand-600 focus:ring-0">
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) old($name, $value) === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @if ($hint)
        <p class="text-xs text-muted">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="text-sm text-red-600" role="alert">{{ $message }}</p>
    @enderror
</div>
