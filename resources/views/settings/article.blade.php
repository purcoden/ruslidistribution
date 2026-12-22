@extends('layouts.app')

@section('title', $article ? 'Edit article' : 'New article')

@section('content')
<div class="mx-auto flex max-w-2xl flex-col gap-5">
    <header>
        <a href="{{ route('settings.content') }}" class="text-sm text-muted underline">← Web content</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $article ? 'Edit article' : 'New article' }}</h1>
        @if ($article?->isPublished())
            <p class="text-muted">Published {{ $article->published_at->format('j M Y') }}.</p>
        @endif
    </header>

    <form method="POST" action="{{ $article ? route('settings.content.articles.update', $article) : route('settings.content.articles.store') }}" enctype="multipart/form-data"
          class="grid gap-4 rounded-xl border border-line bg-white p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the article">
        @csrf
        @if ($article) @method('PUT') @endif
        <x-field name="title" label="Title" required :value="$article?->title" maxlength="140" />
        <x-field name="category" label="Topic" :value="$article?->category" maxlength="40" placeholder="e.g. Buying guide" hint="A short label shown above the title." />
        <x-textarea name="excerpt" label="Summary" required :value="$article?->excerpt" rows="2" maxlength="300" hint="One or two sentences for the article card." />
        <x-textarea name="body" label="Article" required :value="$article?->body" rows="14" maxlength="30000"
                    hint="Leave a blank line between paragraphs. Start a line with ## for a heading and with - for a bullet point." />

        <div class="flex flex-col gap-1.5">
            <label for="cover" class="text-sm font-medium">Cover photo</label>
            @if ($article?->coverUrl())
                <img src="{{ $article->coverUrl() }}" alt="" class="aspect-[16/9] w-full rounded-lg object-cover">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remove_cover" value="1"> Remove this photo</label>
            @endif
            <input id="cover" type="file" name="cover" accept="image/jpeg,image/png,image/webp" class="block w-full rounded-lg border border-line bg-white text-sm file:mr-3 file:min-h-11 file:border-0 file:bg-canvas file:px-4 file:font-semibold">
            <p class="text-xs text-muted">JPG, PNG or WebP up to 8 MB. Landscape works best.</p>
            @error('cover') <p class="text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
        </div>

        <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
            <span>
                <span class="block text-sm font-medium">Published</span>
                <span class="block text-[13px] text-muted">Off keeps it as a draft that only staff see here.</span>
            </span>
            <input type="hidden" name="published" value="0">
            <input type="checkbox" name="published" value="1" class="switch" @checked(old('published', $article?->isPublished() ?? false))>
        </label>
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $article ? 'Save' : 'Add article' }}</button></div>
    </form>

    @if ($article)
        <form method="POST" action="{{ route('settings.content.articles.destroy', $article) }}" data-confirm-title="Delete this article?" data-confirm-message="It is removed from the shop straight away." data-confirm-ok="Delete" data-danger data-loading-text="Deleting…">
            @csrf @method('DELETE')
            <button class="min-h-11 rounded-lg border border-red-300 px-4 text-sm font-medium text-red-700 hover:bg-red-50">Delete article</button>
        </form>
    @endif
</div>
@endsection
