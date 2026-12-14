@extends('layouts.app')

@php
    $editing = $job->exists;
    $qs = collect(old('questions', $job->questions ?? []))->map(function ($q) {
        $ko = $q['knockout'] ?? [];

        return [
            'key' => $q['key'] ?? '', 'label' => $q['label'] ?? '', 'type' => $q['type'] ?? 'yes_no', 'required' => (bool) ($q['required'] ?? true),
            'options' => is_array($q['options'] ?? null) ? implode(', ', $q['options']) : ($q['options'] ?? ''),
            'rule_answer' => $ko['answer'] ?? ($q['rule_answer'] ?? ''), 'rule_min' => $ko['min'] ?? ($q['rule_min'] ?? ''), 'rule_max' => $ko['max'] ?? ($q['rule_max'] ?? ''),
            'rule_accept' => isset($ko['accept']) ? implode(', ', $ko['accept']) : ($q['rule_accept'] ?? ''),
        ];
    })->values()->all();
    $lines = fn ($key) => old($key) !== null ? (is_array(old($key)) ? implode("\n", old($key)) : old($key)) : implode("\n", $job->{$key} ?? []);
@endphp

@section('title', $editing ? 'Ubah lowongan' : 'Lowongan baru')

@section('content')
<div class="mx-auto max-w-4xl">
<form method="POST" action="{{ $editing ? route('recruitment.jobs.update', $job) : route('recruitment.jobs.store') }}" x-data="jobForm({{ \Illuminate\Support\Js::from(['questions' => $qs]) }})" class="flex flex-col gap-5">
    @csrf
    @if ($editing) @method('PUT') @endif

    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('recruitment.jobs.index') }}" class="text-sm text-muted underline">← Kembali</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? $job->title : 'Lowongan baru' }}</h1>
            @if ($editing)<p class="text-sm text-muted">Status: <strong>{{ \App\Modules\Recruitment\Models\JobPosting::STATUSES[$job->status] }}</strong>@if ($job->status === 'open') · tampil di halaman karier @endif</p>@endif
        </div>
        @if ($canUpdate)<button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700">Simpan</button>@endif
    </header>

    @if (! $editing && $templates->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="text-muted">Mulai dari template:</span>
            @foreach ($templates as $template)<a href="{{ route('recruitment.jobs.create', ['template' => $template->id]) }}" class="flex min-h-10 items-center rounded-full border border-line bg-white px-3 hover:bg-canvas">{{ $template->name }}</a>@endforeach
        </div>
    @endif

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-6">
        <x-field name="title" label="Judul lowongan" required class="sm:col-span-4" :value="$job->title" maxlength="160" placeholder="Mis. Staff Operasional Import" />
        <x-select name="employment_type" label="Jenis" required class="sm:col-span-2" :options="\App\Modules\Recruitment\Models\JobPosting::TYPES" :value="$job->employment_type" />
        <x-field name="location" label="Lokasi kerja" class="sm:col-span-2" :value="$job->location" maxlength="120" placeholder="Jakarta Utara" />
        <x-select name="branch_id" label="Cabang (opsional)" placeholder="Semua cabang" class="sm:col-span-2" :options="$branches->pluck('name', 'id')->all()" :value="$job->branch_id" />
        <x-field name="closes_on" label="Ditutup pada (opsional)" type="date" class="sm:col-span-2" :value="$job->closes_on?->format('Y-m-d')" />
        <x-textarea name="description" label="Deskripsi pekerjaan" rows="5" class="sm:col-span-6" :value="$job->description" />
        <x-textarea name="requirements" label="Kualifikasi" rows="5" class="sm:col-span-6" :value="$job->requirements" />
    </section>

    <section class="flex flex-col gap-4 rounded-xl border border-line bg-white p-5">
        <div>
            <h2 class="font-semibold">Penyaringan otomatis</h2>
            <p class="text-sm text-muted">Berjalan otomatis begitu pelamar masuk. Hasilnya saran untuk HRD: tidak ada keputusan yang diambil sistem.</p>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-select name="screening_mode" label="Mode" required :options="\App\Modules\Recruitment\Models\JobPosting::MODES" :value="$job->screening_mode" hint="Mode AI (CV dianonimkan) menyusul di tahap berikutnya." />
            <div class="flex flex-col justify-end gap-2 text-sm">
                <label class="flex min-h-10 items-center gap-3"><input type="hidden" name="cv_required" value="0"><input type="checkbox" name="cv_required" value="1" @checked(old('cv_required', $job->cv_required)) class="size-5 rounded border-line text-brand-600"> Pelamar wajib mengunggah CV</label>
                <label class="flex min-h-10 items-center gap-3"><input type="hidden" name="auto_reject_knockout" value="0"><input type="checkbox" name="auto_reject_knockout" value="1" @checked(old('auto_reject_knockout', $job->auto_reject_knockout)) class="size-5 rounded border-line text-brand-600"> Otomatis pindah ke "Ditolak" bila tidak lolos penyaring</label>
            </div>
        </div>
        <p class="-mt-2 text-xs text-muted">Bawaan: yang tidak lolos hanya ditandai, supaya kandidat bagus tidak terbuang karena salah isi form. Aktifkan "otomatis ditolak" hanya untuk lowongan dengan pelamar sangat banyak.</p>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-textarea name="must_have" label="Kata kunci syarat wajib (satu per baris)" rows="5" :value="$lines('must_have')" hint='Boleh pakai alternatif dengan "|", mis. excel|spreadsheet. Bobot 60%.' />
            <x-textarea name="nice_to_have" label="Kata kunci nilai tambah (satu per baris)" rows="5" :value="$lines('nice_to_have')" hint="Cocok di CV menambah skor. Bobot 25%." />
        </div>
    </section>

    <section class="flex flex-col gap-3 rounded-xl border border-line bg-white p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-semibold">Pertanyaan penyaring</h2>
                <p class="text-sm text-muted">Ditampilkan di form lamaran. Beri syarat wajib agar yang tidak memenuhi langsung ditandai.</p>
            </div>
            <button type="button" @click="add()" x-show="questions.length < 15" class="min-h-10 rounded-lg border border-line px-3 text-sm font-medium text-brand-700 hover:bg-canvas">+ Tambah pertanyaan</button>
        </div>
        <p x-show="questions.length === 0" class="rounded-lg border border-dashed border-line p-4 text-center text-sm text-muted">Belum ada pertanyaan. Contoh: domisili, pengalaman minimal, siap ditempatkan di cabang, punya SIM.</p>

        <template x-for="(q, i) in questions" :key="i">
            <div class="grid gap-3 rounded-lg border border-line p-3 sm:grid-cols-12">
                <input type="hidden" :name="`questions[${i}][key]`" :value="q.key">
                <label class="flex flex-col gap-1 sm:col-span-7"><span class="text-xs font-medium">Pertanyaan</span>
                    <input :name="`questions[${i}][label]`" x-model="q.label" maxlength="160" placeholder="Mis. Berapa tahun pengalaman di bidang logistik?" class="h-11 rounded-lg border border-line px-3"></label>
                <label class="flex flex-col gap-1 sm:col-span-3"><span class="text-xs font-medium">Jenis jawaban</span>
                    <select :name="`questions[${i}][type]`" x-model="q.type" class="h-11 rounded-lg border border-line bg-white px-2">
                        @foreach (\App\Modules\Recruitment\Http\Requests\JobPostingRequest::QUESTION_TYPES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select></label>
                <label class="flex min-h-11 items-end gap-2 pb-2 text-sm sm:col-span-2"><input type="hidden" :name="`questions[${i}][required]`" value="0"><input type="checkbox" :name="`questions[${i}][required]`" value="1" x-model="q.required" class="size-5 rounded border-line text-brand-600"> Wajib</label>

                <label x-show="q.type === 'yes_no'" x-cloak class="flex flex-col gap-1 sm:col-span-6"><span class="text-xs font-medium">Syarat wajib</span>
                    <select :name="`questions[${i}][rule_answer]`" x-model="q.rule_answer" class="h-11 rounded-lg border border-line bg-white px-2"><option value="">Tanpa syarat</option><option value="yes">Harus dijawab Ya</option><option value="no">Harus dijawab Tidak</option></select></label>
                <div x-show="q.type === 'number'" x-cloak class="grid grid-cols-2 gap-3 sm:col-span-6">
                    <label class="flex flex-col gap-1"><span class="text-xs font-medium">Minimal (opsional)</span><input :name="`questions[${i}][rule_min]`" x-model="q.rule_min" inputmode="decimal" class="h-11 rounded-lg border border-line px-3"></label>
                    <label class="flex flex-col gap-1"><span class="text-xs font-medium">Maksimal (opsional)</span><input :name="`questions[${i}][rule_max]`" x-model="q.rule_max" inputmode="decimal" class="h-11 rounded-lg border border-line px-3"></label>
                </div>
                <div x-show="q.type === 'choice'" x-cloak class="grid gap-3 sm:col-span-12 sm:grid-cols-2">
                    <label class="flex flex-col gap-1"><span class="text-xs font-medium">Pilihan (pisahkan dengan koma)</span><input :name="`questions[${i}][options]`" x-model="q.options" placeholder="Jakarta, Bekasi, Tangerang" class="h-11 rounded-lg border border-line px-3"></label>
                    <label class="flex flex-col gap-1"><span class="text-xs font-medium">Pilihan yang diterima (opsional)</span><input :name="`questions[${i}][rule_accept]`" x-model="q.rule_accept" placeholder="Jakarta, Bekasi" class="h-11 rounded-lg border border-line px-3"></label>
                </div>
                <div class="flex items-center justify-end gap-3 text-xs sm:col-span-12">
                    <button type="button" @click="move(i, -1)" x-show="i > 0" class="underline">Naikkan</button>
                    <button type="button" @click="move(i, 1)" x-show="i < questions.length - 1" class="underline">Turunkan</button>
                    <button type="button" @click="remove(i)" class="text-red-700 underline">Hapus</button>
                </div>
            </div>
        </template>
    </section>
</form>

@if ($editing && $canUpdate)
    <section class="mt-5 grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
        <div>
            <h2 class="font-semibold">Publikasi</h2>
            <p class="mb-3 text-sm text-muted">Lowongan berstatus Dibuka tampil di halaman karier dan menerima lamaran.</p>
            <div class="flex flex-wrap gap-2">
                @foreach (['open' => 'Buka lowongan', 'closed' => 'Tutup lowongan', 'draft' => 'Kembalikan ke draf'] as $value => $label)
                    @continue($job->status === $value)
                    <form method="POST" action="{{ route('recruitment.jobs.status', $job) }}">@csrf<input type="hidden" name="status" value="{{ $value }}"><button @class(['min-h-10 rounded-lg px-4 text-sm font-medium', 'bg-brand-600 text-white hover:bg-brand-700' => $value === 'open', 'border border-line hover:bg-canvas' => $value !== 'open'])>{{ $label }}</button></form>
                @endforeach
            </div>
            @error('status')<p class="mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
            @if ($job->status === 'open')<p class="mt-3 break-all text-xs text-muted">Tautan lowongan: <a class="font-mono text-brand-700 underline" target="_blank" rel="noopener" href="{{ route('careers.show', [app(\App\Support\CompanyContext::class)->current()->code, $job->slug]) }}">{{ route('careers.show', [app(\App\Support\CompanyContext::class)->current()->code, $job->slug]) }}</a></p>@endif
        </div>
        <form method="POST" action="{{ route('recruitment.jobs.template', $job) }}" class="flex flex-col gap-2">
            @csrf
            <h2 class="font-semibold">Simpan sebagai template</h2>
            <p class="text-sm text-muted">Pertanyaan dan kata kunci bisa dipakai ulang untuk lowongan sejenis.</p>
            <div class="flex gap-2"><input name="template_name" placeholder="Mis. Staff operasional" maxlength="120" class="h-11 flex-1 rounded-lg border border-line px-3"><button class="min-h-11 rounded-lg border border-line px-4 text-sm font-medium hover:bg-canvas">Simpan</button></div>
            @error('template_name')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </form>
    </section>
    @can('recruitment.delete')
        <form method="POST" action="{{ route('recruitment.jobs.destroy', $job) }}" data-dialog="confirm" data-danger data-confirm-title="Hapus lowongan ini?" data-confirm-message="Hanya bisa bila belum ada pelamar." data-confirm-ok="Hapus" class="mt-3 text-right">@csrf @method('DELETE')
            <button class="text-sm text-red-700 underline">Hapus lowongan</button>
            @error('job')<p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </form>
    @endcan
@endif
</div>
@endsection
