@extends('layouts.app')

@section('title', 'Import customer')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <a href="{{ route('customers.index') }}" class="text-sm text-muted underline">← Customer</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">Import customer dari Excel</h1>
        <p class="text-muted">File Excel (.xlsx), maksimal {{ number_format($maxRows, 0, ',', '.') }} baris dan 5 MB. Baris yang mirip customer yang sudah ada tidak dibuat; Anda memutuskannya setelah import.</p>
    </header>

    <form method="POST" action="{{ route('customers.import.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4 rounded-xl border border-line bg-white p-5">
        @csrf
        <div class="flex flex-col gap-1.5">
            <label for="file" class="text-sm font-medium">File <span class="text-red-600" aria-hidden="true">*</span></label>
            <input id="file" name="file" type="file" required accept=".xlsx" class="rounded-lg border border-line bg-white p-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:font-medium file:text-brand-700">
            @error('file')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>
        <x-select name="branch_id" label="Cabang untuk data ini" placeholder="Tanpa cabang" :options="$branches->pluck('name', 'id')->all()" />
        <input type="hidden" name="create_leads" value="0">
        <label class="flex min-h-11 items-center gap-3 text-sm"><input type="checkbox" name="create_leads" value="1" checked class="size-5 rounded border-line text-brand-600">Buat lead di Inbox Lead untuk setiap customer baru</label>
        <div><button type="submit" class="min-h-12 rounded-lg bg-brand-600 px-6 font-semibold text-white hover:bg-brand-700">Impor</button></div>
    </form>

    <section class="rounded-xl border border-line bg-white p-5 text-sm">
        <h2 class="mb-2 font-semibold">Template kolom</h2>
        <p class="font-mono text-xs text-muted">{{ implode(', ', $columns) }}</p>
        <p class="mt-2 text-muted">Hanya kolom <code>nama</code> yang wajib. <code>jenis</code>: perusahaan atau perorangan. <code>tier</code>: A, B, atau C. Nomor telepon boleh berformat 0812…, +62812…, atau 62812….</p>
        <a href="{{ route('customers.import.template') }}" class="mt-3 inline-flex min-h-11 items-center rounded-lg border border-line px-4 font-medium hover:bg-canvas">Unduh template (.xlsx)</a>
    </section>

    @if ($recent->isNotEmpty())
        <section class="rounded-xl border border-line bg-white p-5 text-sm">
            <h2 class="mb-2 font-semibold">Import terakhir</h2>
            <ul class="divide-y divide-line">
                @foreach ($recent as $batch)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <a class="font-medium text-brand-700 hover:underline" href="{{ route('customers.import.show', $batch) }}">{{ $batch->file_name }}</a>
                        <span class="text-muted">{{ $batch->created_at->translatedFormat('j M H.i') }} · {{ $batch->imported }} masuk, {{ $batch->duplicates }} duplikat, {{ $batch->rejected }} ditolak</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
