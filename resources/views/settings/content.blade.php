@extends('layouts.app')

@section('title', 'Web content')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Settings</h1>
        <p class="text-muted">For {{ $company->name }}. Pictures, articles and testimonials for this company's online shop.</p>
    </header>

    <x-section-tabs group="settings" active="settings.content" />

    @if ($pages)
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="pages-title">
            <div class="border-b border-line px-5 py-4">
                <h2 id="pages-title" class="font-semibold">Page title pictures</h2>
                <p class="text-sm text-muted">The slideshow behind each page's title. Pages without your own pictures show the shop's standard ones.</p>
            </div>
            <ul class="divide-y divide-line">
                @foreach ($pages as $page => $name)
                    @php $own = (int) ($ownImages[$page] ?? 0); @endphp
                    <x-mobile-card :href="$canUpdate ? route('settings.content.pages.edit', $page) : null" :title="$name"
                                   :subtitle="$own ? $own.' '.Str::plural('picture', $own) : 'Standard pictures'"
                                   :status="$own ? 'Your pictures' : null" tone="success">
                        <x-slot:media>
                            <img src="{{ $pageImages[$page][0] }}" alt="" loading="lazy" class="h-12 w-20 rounded-lg bg-canvas object-cover">
                        </x-slot:media>
                    </x-mobile-card>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="articles-title">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div>
                <h2 id="articles-title" class="font-semibold">Articles</h2>
                <p class="text-sm text-muted">Tips, guides and news. The latest three show on the shop's home page.</p>
            </div>
            @if ($canUpdate)
                <a href="{{ route('settings.content.articles.create') }}" class="flex min-h-11 shrink-0 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">New article</a>
            @endif
        </div>
        @if ($articles->isEmpty())
            <p class="px-5 py-4 text-sm text-muted">No articles yet.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($articles as $article)
                    <x-mobile-card :href="$canUpdate ? route('settings.content.articles.edit', $article) : null" :title="$article->title" :subtitle="$article->excerpt"
                                   :status="$article->isPublished() ? 'Published' : 'Draft'" :tone="$article->isPublished() ? 'success' : 'neutral'"
                                   :meta="array_values(array_filter([$article->category, $article->published_at?->format('j M Y'), $article->readMinutes().' min read']))" />
                @endforeach
            </ul>
        @endif
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="testimonials-title">
        <div class="border-b border-line px-5 py-4">
            <h2 id="testimonials-title" class="font-semibold">Testimonials</h2>
            <p class="text-sm text-muted">What customers say about the shop, in their own words and with their permission. Shoppers can send one from the home page; it stays hidden until you publish it.</p>
        </div>
        @if ($testimonials->isEmpty())
            <p class="px-5 py-4 text-sm text-muted">No testimonials yet.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($testimonials as $testimonial)
                    <x-mobile-card :href="$canUpdate ? route('settings.content.testimonials.edit', $testimonial) : null" :title="$testimonial->name.($testimonial->location ? ', '.$testimonial->location : '')" :subtitle="Str::limit($testimonial->quote, 110)"
                                   :status="$testimonial->published ? 'Published' : 'Hidden'" :tone="$testimonial->published ? 'success' : 'neutral'"
                                   :meta="array_values(array_filter([$testimonial->rating ? $testimonial->rating.' ★' : null, $testimonial->product?->name, $testimonial->customer_account_id ? 'Sent from the shop '.$testimonial->created_at->format('j M Y') : null, $testimonial->verified_purchase ? 'Verified buyer' : null]))" />
                @endforeach
            </ul>
        @endif
        @if ($canUpdate)
            <form method="POST" action="{{ route('settings.content.testimonials.store') }}" class="grid gap-4 border-t border-line p-5" data-no-confirm data-loading-text="Adding…" data-error-title="Check the testimonial">
                @csrf
                <h3 class="text-sm font-semibold">Add a testimonial</h3>
                @include('settings.partials.testimonial-fields', ['testimonial' => null])
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Add testimonial</button></div>
            </form>
        @endif
    </section>
</div>
@endsection
