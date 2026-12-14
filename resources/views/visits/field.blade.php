@extends('layouts.field')

@php($isIn = $mode === 'in')
@section('title', $isIn ? 'Check-in kunjungan' : 'Check-out & laporan')
@section('back', route('visits.show', $visit))

@section('content')
<div x-data="field({
        mode: '{{ $mode }}',
        url: '{{ route($isIn ? 'visits.check-in.store' : 'visits.check-out.store', $visit) }}',
        csrf: '{{ csrf_token() }}',
        showUrl: '{{ route('visits.show', $visit) }}',
        radius: {{ $radius }},
        target: {{ $visit->customer->lat !== null ? json_encode(['lat' => (float) $visit->customer->lat, 'lng' => (float) $visit->customer->lng]) : 'null' }},
    })" class="flex flex-col gap-4">

    <section class="rounded-xl border border-line bg-white p-4">
        <h1 class="font-semibold">{{ $visit->customer->name }}</h1>
        <p class="text-sm text-muted">{{ $visit->purpose }} · {{ $visit->scheduled_at->translatedFormat('j M, H.i') }}</p>
    </section>

    {{-- Status GPS --}}
    <section class="rounded-xl border border-line bg-white p-4" aria-live="polite">
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-sm font-semibold">Lokasi</h2>
            <span class="font-mono text-sm" data-testid="accuracy" x-text="accuracyText"></span>
        </div>
        <template x-if="gpsError"><p class="mt-2 text-sm text-red-700" x-text="gpsError"></p></template>
        <template x-if="!gpsError && !position"><p class="mt-2 text-sm text-muted">Mencari sinyal GPS…</p></template>
        <template x-if="position && target">
            <p class="mt-2 text-sm" :class="inRadius ? 'text-brand-700' : 'text-red-700'" data-testid="distance">
                <span x-text="distance + ' m dari lokasi customer'"></span>
                <span x-text="inRadius ? ' · dalam radius' : ' · di luar radius {{ $radius }} m'"></span>
            </p>
        </template>
    </section>

    <form @submit.prevent="submit($event)" class="flex flex-col gap-4">
        @if ($isIn)
            <section class="rounded-xl border border-line bg-white p-4">
                <h2 class="mb-2 text-sm font-semibold">Foto di lokasi <span class="font-normal text-muted">(opsional)</span></h2>
                <p x-show="cameraError" x-text="cameraError" class="text-sm text-red-700"></p>
                <div class="relative overflow-hidden rounded-lg bg-black" x-show="!cameraError">
                    <video x-ref="video" autoplay playsinline muted class="aspect-[4/3] w-full object-cover" x-show="!photo"></video>
                    <img x-show="photo" :src="photoUrl" alt="Foto hasil jepretan" class="aspect-[4/3] w-full object-cover">
                </div>
                <div class="mt-3 flex gap-2" x-show="!cameraError">
                    <button type="button" @click="capture()" x-show="!photo" class="min-h-12 flex-1 rounded-lg bg-brand-600 font-semibold text-white hover:bg-brand-700">Ambil foto</button>
                    <button type="button" @click="retake()" x-show="photo" class="min-h-12 flex-1 rounded-lg border border-line bg-white font-medium">Ulangi foto</button>
                </div>
                <p class="mt-2 text-xs text-muted">Foto harus diambil langsung dari kamera. Unggah dari galeri tidak tersedia.</p>
            </section>
        @else
            <section class="rounded-xl border border-line bg-white p-4">
                <h2 class="mb-3 text-sm font-semibold">Laporan kunjungan</h2>
                <div class="flex flex-col gap-3">
                    @if (config('services.gemini.key'))
                        <div class="rounded-lg border border-brand-100 bg-brand-50 p-3">
                            <label for="ai-notes" class="text-sm font-medium">Catatan singkat (opsional)</label>
                            <textarea id="ai-notes" x-model="aiNotes" rows="3" maxlength="3000" placeholder="Tulis atau dikte apa adanya, mis. ketemu Pak Hendra, minta tarif FCL ke Surabaya, masih terikat kontrak sampai Desember…" class="mt-1.5 w-full rounded-lg border border-line bg-white px-3 py-2"></textarea>
                            <div class="mt-2 flex flex-wrap items-center gap-3">
                                <button type="button" @click="aiDraft('{{ route('visits.report-draft', $visit) }}')" :disabled="aiBusy || aiNotes.trim().length < 15" class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700 disabled:cursor-not-allowed disabled:bg-line disabled:text-muted"><span x-text="aiBusy ? 'Menyusun…' : 'Susun laporan dengan AI'"></span></button>
                                <p class="text-xs text-muted">Hanya catatan ini yang dikirim ke AI (tanpa nama customer dan harga). Hasilnya draf, periksa sebelum mengirim.</p>
                            </div>
                            <p x-show="aiNotice" x-text="aiNotice" x-cloak class="mt-2 text-sm font-medium text-brand-700"></p>
                            <p x-show="aiError" x-text="aiError" x-cloak role="alert" class="mt-2 text-sm text-red-700"></p>
                        </div>
                    @endif
                    <x-select name="outcome" label="Hasil kunjungan" required placeholder="Pilih hasil" :options="collect($outcomes)->mapWithKeys(fn ($o) => [$o->value => $o->label()])->all()" />

                    <fieldset>
                        <legend class="mb-1.5 text-sm font-medium">Layanan yang dibahas</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($services as $value => $label)
                                <label class="flex min-h-11 items-center gap-2 rounded-lg border border-line px-3 text-sm">
                                    <input type="checkbox" name="services[]" value="{{ $value }}" class="size-4 rounded border-line text-brand-600"> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <x-textarea name="summary" label="Ringkasan" rows="4" required placeholder="Siapa yang ditemui, apa yang dibahas, kebutuhan customer…" />
                    <x-textarea name="obstacles" label="Kendala (opsional)" rows="2" />

                    <label class="flex min-h-11 items-center gap-3 text-sm"><input type="checkbox" name="wants_quotation" value="1" class="size-5 rounded border-line text-brand-600"> Customer meminta quotation</label>
                    <label class="flex min-h-11 items-center gap-3 text-sm"><input type="checkbox" name="needs_special_rate" value="1" class="size-5 rounded border-line text-brand-600"> Perlu tarif khusus</label>
                    <div class="flex flex-col gap-1.5">
                        <label for="attachments" class="text-sm font-medium">Lampiran (opsional)</label>
                        <input id="attachments" name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.pdf" class="text-sm file:mr-3 file:min-h-11 file:rounded-lg file:border file:border-line file:bg-white file:px-3">
                        <p class="text-xs text-muted">Maksimal 3 berkas JPG, PNG, atau PDF, 5 MB per berkas. Lampiran ikut tersimpan di draf perangkat ini dan terkirim otomatis bila check-out dilakukan tanpa sinyal.</p>
                        <p x-show="draftFilesRestored > 0" x-cloak class="text-xs font-medium text-brand-700" x-text="draftFilesRestored + ' lampiran dipulihkan dari draf.'"></p>
                    </div>
                    <x-field name="next_follow_up_on" label="Follow-up berikutnya (opsional)" type="date" :min="now()->format('Y-m-d')" hint="Kosong = otomatis {{ config('crm.visits.followup_days') }} hari lagi." />
                </div>
            </section>
        @endif

        <p x-show="error" x-text="error" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"></p>
        <template x-for="(messages, key) in fieldErrors" :key="key">
            <p class="text-sm text-red-700" x-show="key !== 'visit'" x-text="messages[0]"></p>
        </template>

        <button type="submit" :disabled="busy || !ready" class="min-h-14 rounded-xl bg-brand-600 text-base font-bold text-white hover:bg-brand-700 disabled:cursor-not-allowed disabled:bg-line disabled:text-muted">
            <span x-text="busy ? 'Menyimpan…' : '{{ $isIn ? 'Check-in sekarang' : 'Check-out & kirim laporan' }}'"></span>
        </button>
        @unless ($isIn)
            <p class="text-center text-xs text-muted">Lokasi check-out ikut dicatat. <span x-show="draftSaved" x-cloak>Draf laporan tersimpan otomatis di perangkat ini.</span></p>
        @endunless
        @if ($isIn)
            <p class="text-center text-xs text-muted" x-show="!ready && !busy">Tombol aktif setelah GPS terbaca, Anda dalam radius, dan foto sudah diambil.</p>
        @endif
    </form>
</div>
@endsection
