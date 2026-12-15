@if ($url = $product->photoUrl())
    <img src="{{ $url }}" alt="" loading="lazy" class="{{ $size }} shrink-0 rounded-lg border border-line bg-white object-cover">
@else
    <span class="{{ $size }} flex shrink-0 items-center justify-center rounded-lg bg-canvas text-muted" aria-hidden="true">
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8"/></svg>
    </span>
@endif
