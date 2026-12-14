@extends('layouts.field')

@section('title', $task->number)
@section('back', route('messenger.my'))

@section('content')
@php($cfg = ['taskId' => $task->id, 'url' => route('messenger.checkpoint', $task->id), 'proof' => $proof, 'status' => $task->status, 'readyToReturn' => $task->readyToReturn(), 'returned' => $task->returned_at !== null,
    'stops' => $task->stops->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'status' => $s->status])->all()])
<div x-data="messengerWork(@js($cfg))" class="flex flex-col gap-4">
    <header>
        <div class="text-xs font-semibold text-brand-700">{{ $activeCompany->name }}</div>
        <h1 class="text-xl font-bold leading-snug">{{ $task->title }}</h1>
        <p class="text-sm text-muted">{{ $task->kindLabel() }} · diminta {{ $task->requester->name }}@if ($task->due_at) · tenggat {{ $task->due_at->translatedFormat('j M H.i') }}@endif</p>
        @if ($task->notes)<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $task->notes }}</p>@endif
    </header>

    <div class="rounded-lg border px-4 py-3 text-sm" :class="position ? 'border-green-300 bg-green-50 text-green-900' : 'border-amber-300 bg-amber-50 text-amber-900'" role="status">
        <span x-show="position">Lokasi aktif (±<span x-text="Math.round(position?.accuracy ?? 0)"></span> m).</span>
        <span x-show="!position" x-text="gpsError || 'Mencari lokasi… Lokasi wajib aktif untuk mencatat checkpoint.'"></span>
    </div>

    <ol class="flex flex-col gap-3">
        @foreach ($task->stops as $i => $stop)
            <li class="rounded-2xl border border-line bg-white p-4 shadow-sm" x-data="{ s: stops[{{ $i }}] }">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0"><div class="text-xs text-muted">Tujuan {{ $stop->seq }} dari {{ $task->stops->count() }}</div><h2 class="font-semibold leading-snug">{{ $stop->name }}</h2></div>
                    <span class="shrink-0 rounded px-2 py-0.5 text-xs font-semibold" :class="{ 'bg-green-100 text-green-800': s.status === 'done', 'bg-red-100 text-red-800': s.status === 'failed', 'bg-brand-50 text-brand-700': s.status === 'arrived', 'bg-canvas text-muted': s.status === 'pending' }"
                          x-text="({ pending: 'Belum', arrived: 'Tiba', done: 'Selesai', failed: 'Gagal' })[s.status] + (s.queued ? ' · menunggu kirim' : '')"></span>
                </div>
                @if ($stop->address)<p class="mt-1 text-sm text-muted">{{ $stop->address }}</p>@endif
                @if ($stop->items)<p class="mt-2 whitespace-pre-line rounded-lg bg-canvas px-3 py-2 text-sm">{{ $stop->items }}</p>@endif
                <div class="mt-2 flex flex-wrap gap-2 text-sm">
                    <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($stop->name.' '.$stop->address) }}" target="_blank" rel="noopener noreferrer" class="flex min-h-11 items-center rounded-lg border border-line px-3 font-medium">Buka peta</a>
                    @if ($stop->pic_phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $stop->pic_phone) }}" class="flex min-h-11 items-center rounded-lg border border-line px-3 font-medium">Telepon {{ $stop->pic_name }}</a>@endif
                </div>
                <div class="mt-3 grid gap-2" x-show="['pending', 'arrived'].includes(s.status) && !s.queued" x-cloak>
                    <button type="button" x-show="s.status === 'pending'" @click="arrive(s)" class="min-h-12 rounded-xl bg-brand-600 font-bold text-white">Tiba</button>
                    <button type="button" x-show="s.status === 'arrived'" @click="openSheet('finish', s)" class="min-h-12 rounded-xl bg-brand-600 font-bold text-white">Selesai · bukti serah terima</button>
                    <button type="button" @click="openSheet('fail', s)" class="min-h-11 rounded-xl border border-red-300 bg-white font-medium text-red-700">Gagal / tertunda</button>
                </div>
            </li>
        @endforeach
    </ol>

    <div x-show="canReturn" x-cloak class="rounded-2xl border border-brand-600 bg-brand-50 p-4">
        <p class="text-sm font-medium text-brand-900">Semua tujuan sudah ditutup. Catat saat Anda kembali ke kantor.</p>
        <button type="button" @click="comeBack()" class="mt-3 min-h-12 w-full rounded-xl bg-brand-600 font-bold text-white">Sudah kembali ke kantor</button>
    </div>
    <p x-show="returned" x-cloak class="rounded-2xl bg-green-50 p-4 text-center text-sm font-medium text-green-800">Tugas selesai. Terima kasih.</p>

    {{-- Lembar bukti / alasan gagal --}}
    <div x-show="sheet" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/40" @keydown.escape.window="closeSheet()">
        <div class="max-h-[92dvh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white p-5 pb-[calc(1.25rem+env(safe-area-inset-bottom))]" role="dialog" aria-modal="true">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-semibold" x-text="sheet?.mode === 'finish' ? 'Bukti serah terima · ' + sheet?.stop.name : 'Gagal / tertunda · ' + sheet?.stop.name"></h2>
                <button type="button" @click="closeSheet()" class="flex size-11 items-center justify-center rounded-lg" aria-label="Tutup">✕</button></div>

            <div x-show="sheet?.mode === 'finish'" class="flex flex-col gap-3">
                <label class="flex flex-col gap-1 text-sm font-medium">Nama penerima <span x-show="proof.receiver" class="text-red-600">*</span>
                    <input x-model="form.receiver" maxlength="120" autocomplete="off" class="h-12 rounded-lg border border-line px-3 text-base font-normal"></label>

                <div x-show="proof.photo" class="flex flex-col gap-2">
                    <span class="text-sm font-medium">Foto bukti <span class="font-normal text-muted">(opsional, hanya kamera)</span></span>
                    <div class="overflow-hidden rounded-xl bg-black">
                        <video x-ref="video" autoplay playsinline muted class="aspect-[4/3] w-full object-cover" x-show="!photo"></video>
                        <img x-show="photo" :src="photoUrl" alt="Foto bukti" class="aspect-[4/3] w-full object-cover">
                    </div>
                    <p x-show="cameraError" x-text="cameraError" class="text-sm text-amber-800"></p>
                    <div class="flex gap-2">
                        <button type="button" @click="capture()" x-show="!photo && stream" class="min-h-12 flex-1 rounded-lg bg-brand-600 font-semibold text-white">Ambil foto</button>
                        <button type="button" @click="retake(); startCamera()" x-show="photo" class="min-h-12 flex-1 rounded-lg border border-line font-medium">Ulangi foto</button>
                    </div>
                </div>

                <div x-show="proof.signature" class="flex flex-col gap-2">
                    <span class="text-sm font-medium">Tanda tangan penerima <span class="text-red-600">*</span></span>
                    <canvas x-ref="pad" width="600" height="240" class="w-full touch-none rounded-xl border border-line bg-white" @pointerdown="padDown($event)" @pointermove="padMove($event)" @pointerup="padUp()" @pointercancel="padUp()"></canvas>
                    <button type="button" @click="clearSignature()" class="self-start text-sm underline">Hapus tanda tangan</button>
                </div>

                <label class="flex flex-col gap-1 text-sm font-medium">Catatan (opsional)<textarea x-model="form.note" rows="2" maxlength="500" class="rounded-lg border border-line px-3 py-2 text-base font-normal"></textarea></label>
            </div>

            <div x-show="sheet?.mode === 'fail'" class="flex flex-col gap-3">
                <label class="flex flex-col gap-1 text-sm font-medium">Alasan
                    <select x-model="form.reasonPreset" class="h-12 rounded-lg border border-line px-3 text-base font-normal"><template x-for="r in reasons" :key="r"><option :value="r" x-text="r"></option></template></select></label>
                <label class="flex flex-col gap-1 text-sm font-medium"><span x-text="form.reasonPreset === 'Lainnya' ? 'Jelaskan alasan' : 'Keterangan tambahan (opsional)'"></span>
                    <input x-model="form.reason" maxlength="200" class="h-12 rounded-lg border border-line px-3 text-base font-normal"></label>
                <label class="flex flex-col gap-1 text-sm font-medium">Jadwalkan ulang ke (opsional)
                    <input type="datetime-local" x-model="form.reschedule" class="h-12 rounded-lg border border-line px-3 text-base font-normal"></label>
                <label class="flex flex-col gap-1 text-sm font-medium">Catatan (opsional)<textarea x-model="form.note" rows="2" maxlength="500" class="rounded-lg border border-line px-3 py-2 text-base font-normal"></textarea></label>
            </div>

            <button type="button" @click="submitSheet()" class="mt-4 min-h-14 w-full rounded-xl text-base font-bold text-white" :class="sheet?.mode === 'fail' ? 'bg-red-600' : 'bg-brand-600'" x-text="sheet?.mode === 'fail' ? 'Tandai gagal' : 'Selesaikan tujuan'"></button>
        </div>
    </div>
</div>
@endsection
