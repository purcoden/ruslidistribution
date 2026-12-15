@extends('layouts.app')

@section('title', $location ? $location->name : 'Add location')

@section('content')
@php
    $editing = $location !== null;
    $canUpdate ??= true;
    $selected = collect(old('companies', $editing ? $location->companies->pluck('id')->all() : []))->map(fn ($id) => (int) $id);
@endphp
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <a href="{{ route('settings.locations.index') }}" class="text-sm text-muted underline">← Locations</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? $location->name : 'Add location' }}</h1>
    </header>

    <form method="POST" action="{{ $editing ? route('settings.locations.update', $location) : route('settings.locations.store') }}" class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2"
          data-no-confirm data-loading-text="Saving…" data-error-title="Check the location">
        @csrf
        @if ($editing) @method('PUT') @endif
        <fieldset class="contents" @disabled(! $canUpdate)>
            <x-field name="name" label="Name" required :value="$location?->name" maxlength="120" />
            <x-field name="code" label="Code" required :value="$location?->code" maxlength="20" autocomplete="off" hint="Short, e.g. WH or SHOP." />
            <x-select name="type" label="Type" required :options="\App\Modules\Inventory\Models\Location::TYPES" :value="$location?->type ?? 'warehouse'" />
            <x-field name="address" label="Address" :value="$location?->address" maxlength="190" />
            <div class="sm:col-span-2">
                <p class="text-sm font-medium">Companies that keep stock here <span class="text-red-600" aria-hidden="true">*</span></p>
                <div class="mt-2 grid gap-2 sm:grid-cols-3">
                    @foreach ($companies as $company)
                        <label class="flex min-h-11 items-center gap-2.5 rounded-lg border border-line px-3">
                            <input type="checkbox" name="companies[]" value="{{ $company->id }}" class="size-4 rounded border-line text-brand-600" @checked($selected->contains($company->id))>
                            <span class="text-sm">{{ $company->name }}</span>
                        </label>
                    @endforeach
                </div>
                @error('companies')<p class="mt-1.5 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center justify-between gap-4 sm:col-span-2">
                <span><span class="block text-sm font-medium">Active</span><span class="block text-[13px] text-muted">Closed locations can't be used on new documents. A location must be empty to close.</span></span>
                <input type="hidden" name="active" value="0">
                <input type="checkbox" name="active" value="1" class="switch" @checked(old('active', $location?->active ?? true))>
            </label>
            @error('active')<p class="text-sm text-red-600 sm:col-span-2" role="alert">{{ $message }}</p>@enderror
            @if ($canUpdate)
                <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $editing ? 'Save location' : 'Add location' }}</button></div>
            @endif
        </fieldset>
    </form>

    @if ($editing)
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="bins-title">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line px-5 py-4">
                <div>
                    <h2 id="bins-title" class="font-semibold">Bins <span class="text-sm font-normal text-muted">· {{ $location->bins->count() }}</span></h2>
                    <p class="text-sm text-muted">Shelf or rack positions. Each item's bin is set on its stock card.</p>
                </div>
                @if ($location->bins->isNotEmpty() && auth()->user()->can('labels.view'))
                    <a href="{{ route('labels.print', ['location' => $location->id]) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Print bin labels</a>
                @endif
            </div>
            @if ($canUpdate)
                <form method="POST" action="{{ route('settings.locations.bins.store', $location) }}" class="grid gap-3 border-b border-line p-5" data-no-confirm data-loading-text="Adding bins…" data-error-title="Check the bin codes">
                    @csrf
                    <x-textarea name="codes" label="Add bins" rows="2" placeholder="A-01-1, A-01-2, A-01-3" hint="Separate with commas, spaces or new lines. Up to 500 at a time." />
                    <div><button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Add bins</button></div>
                </form>
            @endif
            @if ($location->bins->isEmpty())
                <p class="px-5 py-8 text-center text-sm text-muted">No bins yet.</p>
            @else
                <ul class="flex flex-wrap gap-2 p-5">
                    @foreach ($location->bins->sortBy('code', SORT_NATURAL) as $bin)
                        <li class="flex items-center gap-1 rounded-lg border border-line py-1 pl-3 pr-1 font-mono text-sm">
                            {{ $bin->code }}
                            @if ($canUpdate)
                                <form method="POST" action="{{ route('settings.locations.bins.destroy', [$location, $bin]) }}" data-confirm-title="Remove bin {{ $bin->code }}?" data-confirm-message="Items set to this bin will show no bin." data-confirm-ok="Remove" data-danger>
                                    @csrf @method('DELETE')
                                    <button class="flex size-7 items-center justify-center rounded text-muted hover:bg-red-50 hover:text-red-700" aria-label="Remove bin {{ $bin->code }}">
                                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                                    </button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
</div>
@endsection
