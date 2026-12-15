<li @class(['flex min-h-14 items-center gap-3 px-4 py-2', 'pl-10 bg-canvas/30' => $child])>
    <div class="min-w-0 flex-1">
        <a href="{{ route('products.index', ['category' => $category->id]) }}" class="font-medium hover:underline">{{ $category->name }}</a>
        <p class="text-xs text-muted">{{ $category->products_count }} {{ Str::plural('product', $category->products_count) }}</p>
    </div>
    @if ($canUpdate)
        <a href="{{ route('categories.index', ['edit' => $category->id]) }}" class="flex h-9 items-center rounded-lg border border-line px-3 text-xs font-semibold hover:bg-canvas" aria-label="Edit {{ $category->name }}">Edit</a>
    @endif
    @if ($canDelete && $category->products_count === 0 && ($child || $category->children->isEmpty()))
        <form method="POST" action="{{ route('categories.destroy', $category) }}" data-confirm-title="Delete {{ e($category->name) }}?" data-confirm-message="It has no products." data-confirm-ok="Delete" data-danger>
            @csrf @method('DELETE')
            <button class="flex size-9 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700" aria-label="Delete {{ $category->name }}">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>
            </button>
        </form>
    @endif
</li>
