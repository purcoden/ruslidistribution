@extends('layouts.app')

@section('title', 'Pengaturan rekrutmen')

@section('content')
<div class="mx-auto flex max-w-3xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Pengaturan rekrutmen</h1>
        <p class="text-muted">Berlaku untuk perusahaan aktif. Pool kandidat tiap perusahaan terpisah.</p>
    </header>
    <x-section-tabs group="recruitment" active="recruitment.settings" />

    <section class="rounded-xl border border-line bg-white p-5 text-sm">
        <h2 class="mb-1 font-semibold">Halaman karier</h2>
        <a href="{{ $careerUrl }}" target="_blank" rel="noopener" class="break-all font-mono text-brand-700 underline">{{ $careerUrl }}</a>
    </section>

    <form method="POST" action="{{ route('recruitment.settings.update') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-white p-5">
        @csrf @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            <x-select name="retention_months" label="Masa simpan data kandidat" required :options="$retentionOptions" :value="$settings->retention_months ?? 0" hint="Setelah itu identitas, CV, dan jawaban dihapus otomatis (kecuali yang diterima). Statistik tahap tetap ada." />
            <x-select name="default_mode" label="Mode penyaringan bawaan lowongan baru" required :options="\App\Modules\Recruitment\Models\JobPosting::MODES" :value="$settings->default_mode" hint="Mode AI dengan CV dianonimkan menyusul." />
        </div>
        <x-textarea name="consent_text" label="Teks persetujuan di form lamaran" rows="3" :value="$settings->consent_text ?? \App\Modules\Recruitment\Models\RecruitmentSetting::DEFAULT_CONSENT" />
        <x-textarea name="invite_template" label="Template pesan undangan seleksi" rows="5" :value="$settings->inviteTemplate()" hint="Placeholder: {nama}, {posisi}, {perusahaan}" />
        <x-textarea name="reject_template" label="Template pesan penolakan" rows="5" :value="$settings->rejectTemplate()" hint="Placeholder: {nama}, {posisi}, {perusahaan}" />
        @if ($canUpdate)<div><button class="min-h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700">Simpan</button></div>@endif
    </form>

    <section class="rounded-xl border border-line bg-white p-5">
        <h2 class="mb-3 font-semibold">Template lowongan</h2>
        <ul class="flex flex-col divide-y divide-line">
            @forelse ($templates as $t)
                <li class="flex items-center justify-between gap-3 py-2 text-sm"><span>{{ $t->name }}</span>
                    @if ($canUpdate)<form method="POST" action="{{ route('recruitment.templates.destroy', $t) }}" data-dialog="confirm" data-danger data-confirm-title="Hapus template {{ $t->name }}?" data-confirm-ok="Hapus">@csrf @method('DELETE')<button class="text-xs text-red-700 underline">Hapus</button></form>@endif</li>
            @empty
                <li class="py-2 text-sm text-muted">Belum ada template. Simpan dari halaman ubah lowongan.</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
