@extends('layouts.app')

@section('title', 'Brands')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Products</h1>
        <p class="text-muted">Brands are optional on a product.</p>
    </header>

    <x-section-tabs group="products" active="brands.index" />

    @if ($canUpdate)
        <form method="POST" action="{{ $editing ? route('brands.update', $editing) : route('brands.store') }}" class="grid gap-3 rounded-xl border border-line bg-white p-5 sm:grid-cols-[1fr_auto] sm:items-end"
              data-no-confirm data-loading-text="Saving…" data-error-title="Check the brand">
            @csrf
            @if ($editing) @method('PUT') @endif
            <x-field name="name" :label="$editing ? 'Rename '.$editing->name : 'New brand'" required :value="$editing?->name" maxlength="80" />
            <div class="flex gap-2">
                <button class="min-h-11 flex-1 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Save' : 'Add' }}</button>
                @if ($editing)<a href="{{ route('brands.index') }}" class="flex min-h-11 items-center rounded-lg px-3 text-sm text-muted hover:bg-canvas">Cancel</a>@endif
            </div>
        </form>
    @endif

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Brands">
        @if ($brands->isEmpty())
            <p class="px-5 py-12 text-center text-sm text-muted">No brands yet.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($brands as $brand)
                    <li class="flex min-h-14 items-center gap-3 px-4 py-2">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('products.index', ['brand' => $brand->id]) }}" class="font-medium hover:underline">{{ $brand->name }}</a>
                            <p class="text-xs text-muted">{{ $brand->products_count }} {{ Str::plural('product', $brand->products_count) }}</p>
                        </div>
                        @if ($canUpdate)<a href="{{ route('brands.index', ['edit' => $brand->id]) }}" class="flex h-9 items-center rounded-lg border border-line px-3 text-xs font-semibold hover:bg-canvas" aria-label="Edit {{ $brand->name }}">Edit</a>@endif
                        @if ($canDelete && $brand->products_count === 0)
                            <form method="POST" action="{{ route('brands.destroy', $brand) }}" data-confirm-title="Delete {{ e($brand->name) }}?" data-confirm-ok="Delete" data-danger>
                                @csrf @method('DELETE')
                                <button class="flex size-9 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-red-700" aria-label="Delete {{ $brand->name }}">
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>
                                </button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
@endsection
