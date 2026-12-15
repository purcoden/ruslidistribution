@props(['name', 'label', 'value' => null, 'required' => false, 'hint' => null, 'rows' => 4])
<div {{ $attributes->only('class')->merge(['class' => 'flex flex-col gap-1.5']) }}>
    <label for="{{ $name }}" class="text-sm font-medium">
        {{ $label }}@if ($required)<span class="text-red-600" aria-hidden="true"> *</span>@endif
    </label>
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" @if ($required) required @endif @if ($hint) aria-describedby="{{ $name }}-hint" @endif
              {{ $attributes->except('class') }}
              class="rounded-lg border bg-white px-3 py-2.5 text-base @error($name) border-red-500 @else border-line @enderror focus:border-brand-600 focus:ring-0">{{ old($name, $value) }}</textarea>
    @if ($hint)
        <p id="{{ $name }}-hint" class="text-xs text-muted">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="text-sm text-red-600" role="alert">{{ $message }}</p>
    @enderror
</div>
