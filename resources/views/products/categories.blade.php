@extends('layouts.app')

@section('title', 'Categories')

@section('content')
@php($topLevel = $categories->pluck('name', 'id')->all())
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Products</h1>
        <p class="text-muted">Categories go two levels deep, e.g. Rice › Basmati.</p>
    </header>

    <x-section-tabs group="products" active="categories.index" />

    @if ($canUpdate)
        <form method="POST" action="{{ $editing ? route('categories.update', $editing) : route('categories.store') }}" class="grid gap-3 rounded-xl border border-line bg-white p-5 sm:grid-cols-[1fr_14rem_auto] sm:items-end"
              data-no-confirm data-loading-text="Saving…" data-error-title="Check the category">
            @csrf
            @if ($editing) @method('PUT') @endif
            <x-field name="name" :label="$editing ? 'Rename '.$editing->name : 'New category'" required :value="$editing?->name" maxlength="80" />
            <x-select name="parent_id" label="Inside" placeholder="Top level" :options="collect($topLevel)->except($editing?->id)->all()" :value="$editing?->parent_id" />
            <div class="flex gap-2">
                <button class="min-h-11 flex-1 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Save' : 'Add' }}</button>
                @if ($editing)<a href="{{ route('categories.index') }}" class="flex min-h-11 items-center rounded-lg px-3 text-sm text-muted hover:bg-canvas">Cancel</a>@endif
            </div>
        </form>
    @endif

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-label="Categories">
        @if ($categories->isEmpty())
            <p class="px-5 py-12 text-center text-sm text-muted">No categories yet.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($categories as $category)
                    @include('products.partials.category-row', ['category' => $category, 'child' => false])
                    @foreach ($category->children->sortBy('name') as $child)
                        @include('products.partials.category-row', ['category' => $child, 'child' => true])
                    @endforeach
                @endforeach
            </ul>
        @endif
    </section>
</div>
@endsection
