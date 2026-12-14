@extends('layouts.app')

@section('title', $candidate->name)

@php
    $stages = \App\Modules\Recruitment\Models\Application::STAGES;
    $b = $application->score_breakdown ?? [];
    $erased = $candidate->isErased();
    $questions = collect($job->questions ?? []);
    $answers = $application->answers ?? [];
    $canDecide = in_array($application->stage, \App\Modules\Recruitment\Models\Application::RECOMMENDED_STAGES, true);
@endphp

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('recruitment.applications.index', ['job' => $job->id]) }}" class="text-sm text-muted underline">← Pelamar {{ $job->title }}</a>
            <h1 class="mt-1 flex flex-wrap items-center gap-3 text-2xl font-bold tracking-tight">{{ $candidate->name }} <x-recruit-stage :stage="$application->stage" class="text-sm" /></h1>
            <p class="text-sm text-muted">Melamar <strong>{{ $job->title }}</strong> · {{ \App\Modules\Recruitment\Models\Application::SOURCES[$application->source] ?? $application->source }} · {{ $application->applied_at->translatedFormat('j M Y H:i') }}</p>
        </div>
        @if ($application->score !== null)
            <div class="rounded-xl border border-line bg-white px-5 py-3 text-center"><div class="font-mono text-3xl font-bold tabular-nums">{{ $application->score }}</div><div class="text-xs text-muted">skor kecocokan</div></div>
        @endif
    </header>

    <div class="grid gap-5 lg:grid-cols-[1fr_340px]">
        <div class="flex min-w-0 flex-col gap-5">
            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Kontak</h2>
                @if ($erased)
                    <p class="text-sm text-muted">Data kandidat ini sudah dihapus (permintaan kandidat atau masa simpan berakhir). Hanya statistik tahap yang tersisa.</p>
                @else
                    <dl class="grid gap-2 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-muted">Email</dt><dd>@if ($candidate->email)<a class="text-brand-700 underline" href="mailto:{{ $candidate->email }}">{{ $candidate->email }}</a>@else — @endif</dd></div>
                        <div><dt class="text-xs text-muted">HP / WhatsApp</dt><dd class="font-mono">{{ $candidate->phone_e164 ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-muted">Persetujuan data</dt><dd>{{ $candidate->consent_at?->translatedFormat('j M Y H:i') ?? 'Tidak tercatat (diimpor)' }}</dd></div>
                    </dl>
                @endif
            </section>

            @unless ($erased)
            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Hasil penyaringan otomatis</h2>
                @if (($b['mode'] ?? null) === 'off' || $b === [])
                    <p class="text-sm text-muted">Penyaringan otomatis tidak aktif untuk lowongan ini.</p>
                @else
                    @if ($application->knockout_failed)
                        <div class="mb-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800"><strong>Tidak lolos penyaring.</strong>
                            <ul class="mt-1 list-disc pl-5">@foreach ($application->knockout_reasons ?? [] as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                            <p class="mt-1 text-xs">Hanya penanda: keputusan tetap di tangan HRD.</p></div>
                    @else
                        <p class="mb-3 text-sm font-medium text-green-800">Lolos penyaring.</p>
                    @endif
                    @if (! empty($b['cv_unreadable']))<p class="mb-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">CV tidak terbaca otomatis (mungkin hasil scan), jadi kata kunci tidak dinilai. Periksa CV secara manual.</p>@endif
                    <div class="grid gap-4 text-sm sm:grid-cols-2">
                        @foreach (['must' => 'Syarat wajib', 'nice' => 'Nilai tambah'] as $key => $label)
                            @if (! empty($b[$key]['matched']) || ! empty($b[$key]['missing']))
                                <div><h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-muted">{{ $label }}</h3>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($b[$key]['matched'] as $k)<span class="rounded-md bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">✓ {{ str_replace('|', ' / ', $k) }}</span>@endforeach
                                        @foreach ($b[$key]['missing'] as $k)<span class="rounded-md bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800">✗ {{ str_replace('|', ' / ', $k) }}</span>@endforeach
                                    </div></div>
                            @endif
                        @endforeach
                    </div>
                @endif
            </section>
            @endunless

            @if ($questions->isNotEmpty() && ! $erased)
                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="mb-3 font-semibold">Jawaban pertanyaan penyaring</h2>
                    <dl class="flex flex-col gap-3 text-sm">
                        @foreach ($questions as $q)
                            @php($ans = $answers[$q['key']] ?? null)
                            <div><dt class="text-xs text-muted">{{ $q['label'] }}</dt><dd class="font-medium">{{ $ans === null || $ans === '' ? '—' : ($q['type'] === 'yes_no' ? ($ans === 'yes' ? 'Ya' : 'Tidak') : $ans) }}</dd></div>
                        @endforeach
                    </dl>
                </section>
            @endif

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">CV</h2>
                @if ($candidate->cv_path)
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        <a href="{{ route('recruitment.applications.cv', $application) }}" target="_blank" rel="noopener" class="flex min-h-10 items-center rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Buka CV</a>
                        <span class="text-muted">{{ $candidate->cv_original_name }} · {{ number_format(($candidate->cv_size ?? 0) / 1024, 0, ',', '.') }} KB</span>
                    </div>
                    @if ($candidate->cv_text)
                        <details class="mt-3 text-sm"><summary class="cursor-pointer text-brand-700">Teks CV hasil ekstraksi</summary><pre class="mt-2 max-h-80 overflow-auto whitespace-pre-wrap rounded-lg bg-canvas p-3 text-xs">{{ \Illuminate\Support\Str::limit($candidate->cv_text, 5000) }}</pre></details>
                    @endif
                @else
                    <p class="text-sm text-muted">{{ $erased ? 'CV sudah dihapus.' : 'Tidak ada CV terunggah.' }}</p>
                @endif
            </section>

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Catatan dan riwayat</h2>
                @if ($canUpdate)
                    <form method="POST" action="{{ route('recruitment.applications.note', $application) }}" class="mb-4 flex flex-col gap-2">@csrf
                        <label for="note" class="sr-only">Catatan</label>
                        <textarea id="note" name="note" rows="2" maxlength="2000" placeholder="Catatan HRD (hasil telepon, kesan awal, dll)" class="rounded-lg border border-line px-3 py-2"></textarea>
                        @error('note')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                        <div><button class="min-h-10 rounded-lg border border-line px-4 text-sm font-medium hover:bg-canvas">Tambah catatan</button></div>
                    </form>
                @endif
                <ol class="flex flex-col gap-3 border-l border-line pl-4">
                    @foreach ($application->events as $e)
                        <li class="relative text-sm"><span class="absolute -left-[21px] top-1.5 size-2.5 rounded-full bg-brand-500"></span>
                            <div class="flex flex-wrap items-baseline gap-x-2"><strong>{{ \App\Modules\Recruitment\Models\ApplicationEvent::LABELS[$e->type] ?? $e->type }}</strong><span class="text-xs text-muted">{{ $e->created_at->translatedFormat('j M Y H:i') }}@if ($e->user) · {{ $e->user->name }}@endif</span></div>
                            @if ($e->note)<p class="whitespace-pre-line text-muted">{{ $e->note }}</p>@endif</li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="flex flex-col gap-5">
            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Tahap</h2>
                @if ($canUpdate)
                    <form method="POST" action="{{ route('recruitment.applications.stage', $application) }}" class="flex flex-col gap-3">@csrf
                        <select name="stage" aria-label="Tahap" class="h-11 rounded-lg border border-line bg-white px-3">@foreach ($stages as $value => $label)<option value="{{ $value }}" @selected($application->stage === $value)>{{ $label }}</option>@endforeach</select>
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="notify" value="1" class="mt-0.5 size-5 rounded border-line text-brand-600"> Kirim email ke kandidat (untuk Ditolak dan Interview)</label>
                        @error('stage')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                        <button class="min-h-11 rounded-lg bg-brand-900 text-sm font-semibold text-white">Pindahkan</button>
                    </form>
                    @if ($wa['invite'] || $wa['reject'])
                        <div class="mt-4 flex flex-col gap-2 border-t border-line pt-4 text-sm">
                            <span class="text-xs text-muted">Atau kirim lewat WhatsApp (membuka WhatsApp dengan pesan siap kirim):</span>
                            @if ($wa['invite'])<a href="{{ $wa['invite'] }}" target="_blank" rel="noopener" class="flex min-h-10 items-center justify-center rounded-lg border border-line font-medium hover:bg-canvas">Undang seleksi</a>@endif
                            @if ($wa['reject'])<a href="{{ $wa['reject'] }}" target="_blank" rel="noopener" class="flex min-h-10 items-center justify-center rounded-lg border border-line font-medium hover:bg-canvas">Kabari penolakan</a>@endif
                        </div>
                    @endif
                @else
                    <x-recruit-stage :stage="$application->stage" />
                @endif
            </section>

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-1 font-semibold">Keputusan management</h2>
                <p class="mb-3 text-xs text-muted">Management memutuskan di luar aplikasi: cetak Paket Rekomendasi, minta tanda tangan, lalu catat hasilnya di sini. Tahap Offer dan Diterima butuh keputusan Disetujui.</p>
                @if ($application->decision)
                    <div @class(['mb-3 rounded-lg border p-3 text-sm', 'border-green-200 bg-green-50 text-green-900' => $application->decision === 'approved', 'border-red-200 bg-red-50 text-red-900' => $application->decision === 'rejected', 'border-amber-200 bg-amber-50 text-amber-900' => $application->decision === 'hold'])>
                        <strong>{{ \App\Modules\Recruitment\Models\Application::DECISIONS[$application->decision] }}</strong> · {{ $application->decision_on?->translatedFormat('j M Y') }}
                        @if ($application->decision_note)<p class="mt-1">{{ $application->decision_note }}</p>@endif
                        @if ($application->decision_file_path)<a class="mt-1 inline-block underline" href="{{ route('recruitment.applications.decision-file', $application) }}">Unduh bukti</a>@endif
                    </div>
                @endif
                @if ($canUpdate && $canDecide)
                    <form method="POST" action="{{ route('recruitment.applications.decision', $application) }}" enctype="multipart/form-data" class="flex flex-col gap-3">@csrf
                        <x-select name="decision" label="Keputusan" required placeholder="Pilih" :options="\App\Modules\Recruitment\Models\Application::DECISIONS" :value="$application->decision" />
                        <x-field name="decision_on" label="Tanggal diputuskan" type="date" required :max="now()->format('Y-m-d')" :value="$application->decision_on?->format('Y-m-d') ?? now()->format('Y-m-d')" />
                        <x-field name="decision_note" label="Catatan (opsional)" :value="$application->decision_note" maxlength="1000" />
                        <div class="flex flex-col gap-1.5"><label for="file" class="text-sm font-medium">Bukti persetujuan (opsional)</label><input id="file" name="file" type="file" accept=".pdf,.jpg,.jpeg,.png" class="text-sm file:mr-3 file:min-h-10 file:rounded-lg file:border file:border-line file:bg-white file:px-3"><p class="text-xs text-muted">Scan atau foto lembar yang sudah ditandatangani. PDF/JPG/PNG, maksimal 5 MB.</p>@error('file')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror</div>
                        @error('decision')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                        <button class="min-h-11 rounded-lg bg-brand-600 text-sm font-semibold text-white hover:bg-brand-700">Catat keputusan</button>
                    </form>
                @elseif (! $canDecide && ! $application->decision)
                    <p class="text-sm text-muted">Pindahkan kandidat ke <strong>Shortlist</strong> dulu agar masuk Paket Rekomendasi.</p>
                @endif
            </section>

            @if ($others->isNotEmpty())
                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="mb-2 font-semibold">Lamaran lain dari kandidat ini</h2>
                    <ul class="flex flex-col gap-2 text-sm">@foreach ($others as $o)<li class="flex items-center justify-between gap-2"><a class="text-brand-700 hover:underline" href="{{ route('recruitment.applications.show', $o) }}">{{ $o->job->title }}</a><x-recruit-stage :stage="$o->stage" /></li>@endforeach</ul>
                </section>
            @endif

            @if ($canDelete && ! $erased)
                <form method="POST" action="{{ route('recruitment.applications.erase', $application) }}" data-dialog="confirm" data-danger data-confirm-title="Hapus data kandidat?" data-confirm-message="Identitas, CV, dan jawaban dihapus permanen. Hanya statistik tahap yang tersisa. Tidak bisa dibatalkan." data-confirm-ok="Hapus data" class="text-right">@csrf @method('DELETE')
                    <button class="text-sm text-red-700 underline">Hapus data kandidat (permintaan kandidat)</button>
                </form>
            @endif
        </aside>
    </div>
</div>
@endsection
