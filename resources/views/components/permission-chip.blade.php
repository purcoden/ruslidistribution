{{-- One permission as a tappable chip (44px high), e.g. "View". Wraps on small screens instead of a wide table. --}}
@props(['value', 'label', 'module', 'checked' => false, 'disabled' => false])
<label class="inline-flex min-h-11 cursor-pointer select-none items-center gap-1.5 rounded-full border border-line bg-white px-3.5 text-sm font-medium text-ink/80 has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 has-[:checked]:text-brand-800 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-brand-600">
    <input type="checkbox" name="{{ $attributes->get('name', 'permissions[]') }}" value="{{ $value }}" @checked($checked) @disabled($disabled) {{ $attributes->except('name') }} class="peer sr-only" aria-label="{{ $module }}: {{ $label }}">
    <svg class="hidden size-4 text-brand-600 peer-checked:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>
    {{ ucfirst($label) }}
</label>
