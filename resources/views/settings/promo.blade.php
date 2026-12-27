@extends('layouts.app')

@section('title', 'Edit '.$promo->code)

@section('content')
<div class="mx-auto flex max-w-xl flex-col gap-5">
    <header>
        <a href="{{ route('settings.promotions') }}" class="text-sm text-muted underline">← Promotions</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Edit {{ $promo->code }}</h1>
        <p class="text-muted">Used {{ $promo->used_count }} {{ Str::plural('time', $promo->used_count) }}.</p>
    </header>

    <form method="POST" action="{{ route('settings.store.promos.update', $promo) }}" class="grid gap-4 rounded-xl border border-line bg-white p-5" data-no-confirm data-loading-text="Saving…" data-error-title="Check the promo code">
        @csrf @method('PUT')
        @include('settings.partials.promo-fields', ['promo' => $promo])
        <label class="flex items-center justify-between gap-4 rounded-lg border border-line px-3 py-2.5">
            <span>
                <span class="block text-sm font-medium">Active</span>
                <span class="block text-[13px] text-muted">Turn off to stop new orders using it.</span>
            </span>
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" class="switch" @checked(old('active', $promo->active))>
        </label>
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Save</button></div>
    </form>
</div>
@endsection
