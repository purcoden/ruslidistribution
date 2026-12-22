@extends('layouts.app')

@section('title', 'Testimonial from '.$testimonial->name)

@section('content')
<div class="mx-auto flex max-w-xl flex-col gap-5">
    <header>
        <a href="{{ route('settings.content') }}" class="text-sm text-muted underline">← Web content</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Testimonial from {{ $testimonial->name }}</h1>
    </header>

    <form method="POST" action="{{ route('settings.content.testimonials.update', $testimonial) }}" class="grid gap-4 rounded-xl border border-line bg-white p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the testimonial">
        @csrf @method('PUT')
        @include('settings.partials.testimonial-fields', ['testimonial' => $testimonial])
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save</button></div>
    </form>

    <form method="POST" action="{{ route('settings.content.testimonials.destroy', $testimonial) }}" data-confirm-title="Delete this testimonial?" data-confirm-message="It is removed from the shop straight away." data-confirm-ok="Delete" data-danger data-loading-text="Deleting…">
        @csrf @method('DELETE')
        <button class="min-h-11 rounded-lg border border-red-300 px-4 text-sm font-medium text-red-700 hover:bg-red-50">Delete testimonial</button>
    </form>
</div>
@endsection
