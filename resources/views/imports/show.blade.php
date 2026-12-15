@extends('layouts.app')

@section('title', 'Import '.Str::lower($importer->label()))

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <a href="{{ route($importer->indexRoute()) }}" class="text-sm text-muted underline">← {{ $importer->label() }}</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Import {{ Str::lower($importer->label()) }}</h1>
        <p class="text-muted">Into {{ $activeCompany->name }}. You see every problem before anything is saved, and the file is imported completely or not at all.</p>
    </header>

    <ol class="grid gap-4">
        <li class="grid gap-3 rounded-xl border border-line bg-white p-5">
            <div>
                <h2 class="font-semibold">1. Download the template</h2>
                <p class="text-sm text-muted">The Excel file has an Example sheet and Instructions. Keep the column names in the first row.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('imports.template', [$importer->type(), 'xlsx']) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">Excel template (.xlsx)</a>
                <a href="{{ route('imports.template', [$importer->type(), 'csv']) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-semibold hover:bg-canvas">CSV template</a>
            </div>
        </li>

        <li class="grid gap-3 rounded-xl border border-line bg-white p-5">
            <h2 class="font-semibold">2. Fill it in and upload it</h2>
            <form method="POST" action="{{ route('imports.upload', $importer->type()) }}" enctype="multipart/form-data" class="grid gap-3"
                  data-no-confirm data-quiet-success data-loading-text="Checking the file…" data-error-title="Check the file">
                @csrf
                <label class="flex flex-col gap-1.5">
                    <span class="text-sm font-medium">File (.xlsx or .csv, up to 5 MB and {{ number_format(\App\Modules\Imports\Support\Spreadsheet::MAX_ROWS) }} rows)</span>
                    <input type="file" name="file" accept=".xlsx,.csv" required class="block w-full rounded-lg border border-line bg-white text-sm file:mr-3 file:min-h-11 file:border-0 file:bg-canvas file:px-4 file:font-semibold">
                </label>
                @error('file')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Check file</button></div>
            </form>
        </li>
    </ol>

    <section class="overflow-hidden rounded-xl border border-line bg-white" aria-labelledby="columns-title">
        <h2 id="columns-title" class="border-b border-line px-5 py-4 font-semibold">Columns</h2>
        <dl class="divide-y divide-line text-sm">
            @foreach ($importer->columns() as [$header, $required, $help, $example])
                <div class="grid gap-1 px-5 py-3 sm:grid-cols-[12rem_1fr] sm:gap-4">
                    <dt class="font-medium">{{ $header }}@if ($required)<span class="text-red-600"> *</span>@endif</dt>
                    <dd class="text-muted">{{ $help ?: '—' }}@if (filled($example)) <span class="whitespace-nowrap">e.g. <span class="font-mono text-ink">{{ $example }}</span></span>@endif</dd>
                </div>
            @endforeach
        </dl>
    </section>
</div>
@endsection
