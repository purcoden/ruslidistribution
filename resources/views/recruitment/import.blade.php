@extends('layouts.app')

@section('title', 'Impor pelamar')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Impor pelamar</h1>
        <p class="text-muted">Untuk pelamar yang masuk lewat Jobstreet atau jalur lain: unggah CV-nya atau daftar CSV.</p>
    </header>
    <x-section-tabs group="recruitment" active="recruitment.import" />

    @if (session('import_failed'))
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert"><strong>Tidak semua berhasil:</strong><ul class="mt-1 list-disc pl-5">@foreach (session('import_failed') as $msg)<li>{{ $msg }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('recruitment.import.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4 rounded-xl border border-line bg-white p-5">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <x-select name="job_id" label="Lowongan tujuan" required placeholder="Pilih lowongan" :options="$jobs->pluck('title', 'id')->all()" />
            <x-select name="source" label="Sumber" required :options="\App\Modules\Recruitment\Models\Application::SOURCES" value="jobstreet" />
        </div>
        <div class="flex flex-col gap-1.5">
            <label for="cvs" class="text-sm font-medium">CV (bisa banyak sekaligus)</label>
            <input id="cvs" name="cvs[]" type="file" multiple accept=".pdf,.doc,.docx" class="text-sm file:mr-3 file:min-h-10 file:rounded-lg file:border file:border-line file:bg-white file:px-3">
            <p class="text-xs text-muted">PDF/DOC/DOCX, maksimal {{ $maxFiles }} berkas per unggahan, 5 MB per berkas. Nama diambil dari nama berkas; email dan HP dibaca dari isi CV untuk mendeteksi duplikat.</p>
            @error('cvs')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
            @error('cvs.*')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="flex flex-col gap-1.5">
            <label for="csv" class="text-sm font-medium">Atau file CSV</label>
            <input id="csv" name="csv" type="file" accept=".csv,.txt" class="text-sm file:mr-3 file:min-h-10 file:rounded-lg file:border file:border-line file:bg-white file:px-3">
            <p class="text-xs text-muted">Baris pertama berisi judul kolom: <code>nama</code>, <code>email</code>, <code>telepon</code> (nama wajib). Maksimal 500 baris.</p>
            @error('csv')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>
        <p class="rounded-lg bg-canvas p-3 text-xs text-muted">Pelamar hasil impor belum menjawab pertanyaan penyaring, jadi hanya skor kata kunci dari CV yang dihitung dan tidak ada yang ditandai gagal penyaring. Pelamar yang sudah ada (email, HP, atau CV sama) dilewati.</p>
        <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700">Impor</button></div>
    </form>
</div>
@endsection
