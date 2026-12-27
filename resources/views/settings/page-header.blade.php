@extends('layouts.app')

@section('title', $name.' page pictures')

@section('content')
<div class="mx-auto flex max-w-2xl flex-col gap-5">
    <header>
        <a href="{{ route('settings.content') }}" class="text-sm text-muted underline">← Web content</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $name }} page</h1>
        <p class="text-muted">Pictures behind the page title. With two or more, they change every few seconds.</p>
    </header>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="current-title">
        <div class="flex items-baseline justify-between gap-4 border-b border-line px-5 py-4">
            <h2 id="current-title" class="font-semibold">{{ $images->isEmpty() ? 'Standard pictures' : 'Your pictures' }}</h2>
            @if ($images->isNotEmpty())<p class="text-sm tabular-nums text-muted">{{ $images->count() }} of {{ $max }}</p>@endif
        </div>
        @if ($images->isEmpty())
            <div class="p-5">
                <ul class="grid grid-cols-3 gap-2">
                    @foreach ($standard as $url)
                        <li><img src="{{ $url }}" alt="" class="aspect-[16/9] w-full rounded-lg bg-canvas object-cover"></li>
                    @endforeach
                </ul>
                <p class="mt-3 text-sm text-muted">The shop shows these until you add your own.</p>
            </div>
        @else
            <ol class="divide-y divide-line">
                @foreach ($images as $image)
                    <li class="flex items-center gap-3 px-5 py-3">
                        <img src="{{ $image->url() }}" alt="Picture {{ $loop->iteration }}" class="aspect-[16/9] w-28 shrink-0 rounded-lg bg-canvas object-cover sm:w-40">
                        <p class="min-w-0 flex-1 text-sm text-muted">{{ $loop->first ? 'Shown first' : '' }}</p>
                        @if ($images->count() > 1)
                            <form method="POST" action="{{ route('settings.content.page-images.move', $image) }}" class="flex" data-no-confirm data-loading-text="Saving…">
                                @csrf @method('PATCH')
                                <button name="direction" value="earlier" @disabled($loop->first) aria-label="Move picture {{ $loop->iteration }} up" class="grid size-11 place-items-center rounded-lg text-ink hover:bg-canvas disabled:opacity-30">
                                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6"/></svg>
                                </button>
                                <button name="direction" value="later" @disabled($loop->last) aria-label="Move picture {{ $loop->iteration }} down" class="grid size-11 place-items-center rounded-lg text-ink hover:bg-canvas disabled:opacity-30">
                                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M6 13l6 6 6-6"/></svg>
                                </button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('settings.content.page-images.destroy', $image) }}" data-danger data-confirm-title="Remove this picture?" data-confirm-message="{{ $images->count() === 1 ? 'The page goes back to the standard pictures.' : 'It disappears from the page straight away.' }}" data-confirm-ok="Remove" data-loading-text="Removing…">
                            @csrf @method('DELETE')
                            <button aria-label="Remove picture {{ $loop->iteration }}" class="grid size-11 place-items-center rounded-lg text-red-700 hover:bg-red-50">
                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/></svg>
                            </button>
                        </form>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>

    @if ($images->count() < $max)
        <form method="POST" action="{{ route('settings.content.pages.store', $page) }}" enctype="multipart/form-data" x-data="pagePictures({ room: {{ $max - $images->count() }} })"
              class="grid gap-4 rounded-xl border border-line bg-white p-5" data-no-confirm data-loading-text="Uploading…" data-error-title="Check the pictures">
            @csrf
            <div>
                <h2 class="font-semibold">Add pictures</h2>
                <p class="text-sm text-muted">Wide photos work best, at least 1600 pixels across. The title sits at the bottom left, so keep the subject to the middle or right.</p>
            </div>
            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <template x-for="(picture, i) in pictures" :key="picture.url">
                    <li class="relative">
                        <img :src="picture.url" alt="" class="aspect-[16/9] w-full rounded-lg object-cover">
                        <button type="button" @click="drop(i)" :aria-label="`Don't add picture ${i + 1}`" class="absolute right-1 top-1 grid size-8 place-items-center rounded-full bg-white text-ink shadow">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </li>
                </template>
                <li x-show="pictures.length < room">
                    <label class="flex aspect-[16/9] w-full cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-line text-xs font-medium text-muted focus-within:border-brand-600 hover:bg-canvas">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        <span x-text="busy ? 'Preparing…' : 'Choose pictures'">Choose pictures</span>
                        <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="add($event)">
                    </label>
                </li>
            </ul>
            <input type="file" name="images[]" multiple x-ref="files" class="hidden" tabindex="-1" aria-hidden="true">
            @foreach (collect($errors->get('images'))->merge(collect($errors->get('images.*'))->flatten())->unique() as $message)
                <p class="text-sm text-red-600" role="alert">{{ $message }}</p>
            @endforeach
            <p class="text-xs text-muted">JPG, PNG or WebP up to 8 MB. Large photos are resized before upload.</p>
            <div><button :disabled="busy || !pictures.length" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700 disabled:opacity-50">Add to page</button></div>
        </form>
    @endif
</div>
@endsection
