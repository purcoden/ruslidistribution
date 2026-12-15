@extends('layouts.app')

@section('title', 'Check import')

@php($problemRows = count($check->errors))

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5 pb-24">
    <header>
        <a href="{{ route('imports.show', $importer->type()) }}" class="text-sm text-muted underline">← Import {{ Str::lower($importer->label()) }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $fileName }}</h1>
        <p class="text-muted">{{ $rows }} {{ Str::plural('row', $rows) }} into {{ $activeCompany->name }}.</p>
    </header>

    @if ($rows === 0)
        <p class="rounded-xl border border-amber-300 bg-amber-50 px-5 py-4 text-amber-900">The file has column names but no rows to import.</p>
    @elseif ($problemRows)
        <section class="overflow-hidden rounded-xl border border-red-200 bg-white" aria-labelledby="problems-title">
            <div class="border-b border-red-200 bg-red-50 px-5 py-4">
                <h2 id="problems-title" class="font-semibold text-red-800">{{ $problemRows }} {{ $problemRows === 1 ? 'row has' : 'rows have' }} problems</h2>
                <p class="text-sm text-red-800">Nothing was saved. Fix these rows in the file and upload it again.</p>
            </div>
            <ul class="divide-y divide-line">
                @foreach (collect($check->errors)->sortKeys()->take(200) as $row => $messages)
                    <li class="grid gap-1 px-5 py-3 sm:grid-cols-[5rem_1fr] sm:gap-4">
                        <span class="text-sm font-semibold">Row {{ $row }}</span>
                        <ul class="grid gap-0.5 text-sm">@foreach ($messages as $message)<li>{{ $message }}</li>@endforeach</ul>
                    </li>
                @endforeach
            </ul>
            @if ($problemRows > 200)<p class="border-t border-line px-5 py-3 text-sm text-muted">And {{ $problemRows - 200 }} more rows.</p>@endif
        </section>
    @endif

    @if ($check->preview !== [])
        <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="preview-title">
            <h2 id="preview-title" class="border-b border-line px-5 py-4 font-semibold">{{ count($check->items) }} {{ Str::plural(Str::singular(Str::lower($importer->label())), count($check->items)) }} in the file</h2>
            <ul class="divide-y divide-line">
                @foreach (array_slice($check->preview, 0, 100) as $item)
                    <li @class(['flex items-start justify-between gap-3 px-5 py-3', 'bg-red-50/50' => isset($check->errors[$item['row']])])>
                        <div class="min-w-0">
                            <p class="truncate font-semibold">{{ $item['title'] ?: '—' }}</p>
                            @if ($item['subtitle'])<p class="truncate text-[13px] text-muted">{{ $item['subtitle'] }}</p>@endif
                            @if ($item['note'])<p class="text-[13px] text-brand-700">{{ $item['note'] }}</p>@endif
                        </div>
                        <span class="shrink-0 text-xs text-muted">Row {{ $item['row'] }}</span>
                    </li>
                @endforeach
            </ul>
            @if (count($check->preview) > 100)<p class="border-t border-line px-5 py-3 text-sm text-muted">And {{ count($check->preview) - 100 }} more.</p>@endif
        </section>
    @endif

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur lg:left-[240px]">
        <div class="mx-auto flex max-w-3xl items-center justify-end gap-2">
            <a href="{{ route('imports.show', $importer->type()) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Upload another file</a>
            @if ($check->ok() && $rows > 0)
                <form method="POST" action="{{ route('imports.run', [$importer->type(), $token]) }}"
                      data-confirm-title="Import {{ count($check->items) }} {{ Str::plural(Str::singular(Str::lower($importer->label())), count($check->items)) }}?"
                      data-confirm-message="Into {{ $activeCompany->name }}." data-confirm-ok="Import" data-loading-text="Importing…">
                    @csrf
                    <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Import</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
