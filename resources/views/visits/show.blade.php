@extends('layouts.app')

@section('title', 'Kunjungan · '.$visit->customer->name)

@section('content')
@php($customer = $visit->customer)
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('visits.index') }}" class="text-sm text-muted underline">← Kunjungan</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $customer->name }}</h1>
            <p class="text-muted">{{ $visit->purpose }} · {{ $visit->scheduled_at->translatedFormat('l, j F Y H.i') }}</p>
            <div class="mt-2 flex flex-wrap gap-2"><x-visit-badges :visit="$visit" /></div>
        </div>
        @if ($canPerform)
            <div class="flex gap-2">
                @if ($visit->canCheckIn())
                    <a href="{{ route('visits.check-in', $visit) }}" class="flex min-h-12 items-center rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Check-in</a>
                @elseif ($visit->canCheckOut())
                    <a href="{{ route('visits.check-out', $visit) }}" class="flex min-h-12 items-center rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Check-out &amp; laporan</a>
                @endif
            </div>
        @endif
    </header>

    @if ($visit->status->value === 'done' && ($canPerform || $visit->returned_office_at))
        <section class="rounded-xl border border-line bg-white p-5" x-data="officeReturn({ url: '{{ route('visits.return', $visit) }}', done: {{ $visit->returned_office_at ? 'true' : 'false' }} })" aria-label="Kembali ke kantor">
            @if ($visit->returned_office_at)
                <p class="text-sm"><span class="font-semibold">Kembali ke kantor</span> · {{ $visit->returned_office_at->setTimezone(config('app.timezone'))->translatedFormat('j M H.i') }}@if ($visit->checked_out_at) <span class="text-muted">({{ (int) $visit->checked_out_at->diffInMinutes($visit->returned_office_at, true) }} menit setelah check-out)</span>@endif</p>
            @else
                <div x-show="!done" class="flex flex-wrap items-center justify-between gap-3">
                    <div><h2 class="font-semibold">Kembali ke kantor</h2><p class="text-sm text-muted">Catat saat Anda sudah kembali ke kantor. Lokasi wajib aktif.</p></div>
                    <button type="button" @click="submit()" :disabled="busy" class="min-h-12 rounded-xl bg-brand-600 px-5 font-bold text-white disabled:opacity-50">Sudah kembali ke kantor</button>
                </div>
                <p x-show="done" x-cloak class="text-sm font-medium text-green-800">Tercatat. Terima kasih.</p>
            @endif
        </section>
    @endif

    @if ($canDecide && $visit->approval->value === 'pending')
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-5">
            <h2 class="font-semibold text-amber-900">Jadwal menunggu persetujuan</h2>
            <form method="POST" action="{{ route('visits.approval', $visit) }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf @method('PATCH')
                <x-field name="note" label="Catatan (wajib bila menolak)" class="min-w-64 flex-1" />
                <button name="decision" value="reject" class="min-h-11 rounded-lg border border-line bg-white px-4 font-medium">Tolak</button>
                <button name="decision" value="approve" class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Setujui</button>
            </form>
        </section>
    @endif

    @if ($integrity)
        <section class="rounded-xl border border-line bg-white p-5" aria-label="Pemeriksaan integritas">
            <h2 class="mb-3 font-semibold">Pemeriksaan integritas</h2>
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($integrity as $tile)
                    <li @class(['rounded-lg border p-3 text-sm', 'border-amber-300 bg-amber-50' => $tile['flag'], 'border-line' => ! $tile['flag']])>
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium">{{ $tile['label'] }}</span>
                            <span @class(['rounded px-1.5 py-0.5 text-xs font-semibold', 'bg-amber-200 text-amber-900' => $tile['flag'], 'bg-green-100 text-green-800' => ! $tile['flag']])>{{ $tile['flag'] ? 'Ditandai' : 'OK' }}</span>
                        </div>
                        <p class="mt-1 text-xs text-muted">{{ $tile['flag'] ?? $tile['value'] }}</p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($visit->flags->isNotEmpty())
        <section class="rounded-xl border border-amber-300 bg-white p-5">
            <h2 class="font-semibold">Temuan sistem</h2>
            <ul class="mt-2 flex flex-col gap-2 text-sm">
                @foreach ($visit->flags as $flag)
                    <li><span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">{{ $flag->rule->label() }}</span> <span class="text-muted">{{ $flag->detail }}</span></li>
                @endforeach
            </ul>
            @if ($visit->review->value !== 'pending' && $visit->review->value !== 'none')
                <p class="mt-3 text-sm">{{ $visit->review->label() }}@if ($visit->review_note) — “{{ $visit->review_note }}”@endif</p>
            @endif
            @if ($visit->clarification_at)
                <div class="mt-4 rounded-lg border border-line bg-canvas p-3 text-sm">
                    <div class="text-xs font-semibold text-muted">Klarifikasi diminta · {{ $visit->clarification_at->translatedFormat('j M H.i') }}</div>
                    <p class="mt-1 whitespace-pre-line">{{ $visit->clarification_note }}</p>
                    @if ($visit->clarification_replied_at)
                        <div class="mt-3 border-t border-line pt-2"><div class="text-xs font-semibold text-muted">Jawaban sales · {{ $visit->clarification_replied_at->translatedFormat('j M H.i') }}</div><p class="mt-1 whitespace-pre-line">{{ $visit->clarification_reply }}</p></div>
                    @else
                        <p class="mt-2 text-xs text-amber-800">Menunggu jawaban sales.</p>
                    @endif
                </div>
            @endif

            @if ($canPerform && $visit->clarification_at && ! $visit->clarification_replied_at && $visit->review->value === 'pending')
                <form method="POST" action="{{ route('visits.clarification', $visit) }}" class="mt-3 flex flex-col gap-2" data-confirm-title="Kirim penjelasan?" data-confirm-message="Penjelasan Anda dikirim ke supervisor." data-confirm-ok="Kirim">
                    @csrf
                    <x-textarea name="reply" label="Penjelasan Anda" rows="3" required />
                    <div><button class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Kirim penjelasan</button></div>
                </form>
            @endif

            @if ($canDecide && $visit->review->value === 'pending' && (! $visit->clarification_at || $visit->clarification_replied_at))
                <form method="POST" action="{{ route('visits.clarify', $visit) }}" class="mt-4 flex flex-wrap items-end gap-3 border-t border-line pt-4" data-confirm-title="Minta klarifikasi sales?" data-confirm-message="Sales diberi tahu. Review tetap menunggu keputusan Anda." data-confirm-ok="Minta">
                    @csrf
                    <x-field name="note" label="Yang perlu dijelaskan sales" class="min-w-64 flex-1" maxlength="500" required />
                    <button class="min-h-11 rounded-lg border border-line bg-white px-4 font-medium">Minta klarifikasi sales</button>
                </form>
            @endif

            @if ($canDecide && $visit->review->value === 'pending')
                <form method="POST" action="{{ route('visits.review', $visit) }}" class="mt-4 flex flex-wrap items-end gap-3 border-t border-line pt-4">
                    @csrf @method('PATCH')
                    <x-field name="note" label="Catatan (wajib bila menolak)" class="min-w-64 flex-1" />
                    <button name="decision" value="reject" class="min-h-11 rounded-lg border border-red-300 bg-white px-4 font-medium text-red-700">Tolak kunjungan</button>
                    <button name="decision" value="validate" class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Validasi</button>
                </form>
            @endif
        </section>
    @endif

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="flex flex-col gap-5 lg:col-span-2">
            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Detail</h2>
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted">Sales</dt><dd>{{ $visit->user->name }}</dd></div>
                    <div><dt class="text-muted">Opportunity</dt><dd>{{ $visit->opportunity?->title ?? '—' }}</dd></div>
                    <div><dt class="text-muted">Check-in</dt><dd>{{ $visit->checked_in_at?->translatedFormat('j M H.i') ?? '—' }}</dd></div>
                    <div><dt class="text-muted">Check-out</dt><dd>{{ $visit->checked_out_at?->translatedFormat('j M H.i') ?? '—' }}</dd></div>
                    @if ($visit->approval->value === 'rejected' && $visit->approval_note)
                        <div class="sm:col-span-2"><dt class="text-muted">Alasan penolakan jadwal</dt><dd>{{ $visit->approval_note }}</dd></div>
                    @endif
                </dl>
            </section>

            @if ($visit->report)
                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="mb-3 font-semibold">Laporan</h2>
                    <dl class="grid gap-3 text-sm">
                        <div><dt class="text-muted">Hasil</dt><dd class="font-semibold">{{ $visit->report->outcome->label() }}</dd></div>
                        <div><dt class="text-muted">Layanan dibahas</dt><dd>{{ collect($visit->report->services ?? [])->map(fn ($s) => $services[$s] ?? $s)->join(', ') ?: '—' }}</dd></div>
                        <div><dt class="text-muted">Ringkasan</dt><dd class="whitespace-pre-line">{{ $visit->report->summary }}</dd></div>
                        @if ($visit->report->obstacles)<div><dt class="text-muted">Kendala</dt><dd class="whitespace-pre-line">{{ $visit->report->obstacles }}</dd></div>@endif
                        <div class="flex flex-wrap gap-2">
                            @if ($visit->report->wants_quotation)<span class="rounded bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">Minta quotation</span>@endif
                            @if ($visit->report->needs_special_rate)<span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Tarif khusus</span>@endif
                        </div>
                    </dl>
                </section>
            @endif

            @if ($visit->attachments->isNotEmpty())
                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="mb-3 font-semibold">Lampiran laporan</h2>
                    <ul class="flex flex-col gap-2 text-sm">
                        @foreach ($visit->attachments as $file)
                            <li class="flex items-center justify-between gap-3"><span class="min-w-0 truncate">{{ $file->original_name }} <span class="text-xs text-muted">· {{ number_format($file->size / 1024, 0, ',', '.') }} KB</span></span><a href="{{ route('visits.attachment', [$visit, $file]) }}" class="flex min-h-10 items-center rounded-lg border border-line px-3 text-xs font-medium">Unduh</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($visit->gpsLogs->isNotEmpty())
                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="mb-3 font-semibold">Catatan GPS</h2>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="text-muted"><tr><th class="w-8 py-1 pr-3">No.</th><th class="py-1 pr-3">Waktu server</th><th class="pr-3">Jenis</th><th class="pr-3">Koordinat</th><th class="pr-3">Akurasi</th><th class="pr-3">Jarak</th><th>Hasil</th></tr></thead>
                            <tbody class="font-mono">
                                @foreach ($visit->gpsLogs as $log)
                                    <tr class="border-t border-line">
                                        <td class="py-1.5 pr-3">{{ $loop->iteration }}</td>
                                        <td class="pr-3">{{ $log->server_time->format('d/m H:i:s') }}</td>
                                        <td class="pr-3">{{ $log->kind === 'in' ? 'Masuk' : 'Keluar' }}</td>
                                        <td class="pr-3">{{ number_format($log->lat, 6) }}, {{ number_format($log->lng, 6) }}</td>
                                        <td class="pr-3">{{ $log->accuracy_m !== null ? '±'.$log->accuracy_m.' m' : '—' }}</td>
                                        <td class="pr-3">{{ $log->distance_m !== null ? $log->distance_m.' m' : '—' }}</td>
                                        <td class="{{ $log->accepted ? '' : 'text-red-700' }}">{{ $log->accepted ? 'Diterima' : 'Ditolak' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        <div class="flex flex-col gap-5">
            @if ($visit->checked_in_at)
                @php($hasPhoto = $visit->gpsLogs->where('kind', 'in')->where('accepted', true)->whereNotNull('photo_path')->isNotEmpty())
                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="mb-3 font-semibold">Foto check-in</h2>
                    @if ($hasPhoto)
                        <img src="{{ route('visits.photo', $visit) }}" alt="Foto check-in di lokasi customer" class="w-full rounded-lg border border-line" loading="lazy">
                    @else
                        <p class="text-sm text-muted">Check-in dilakukan tanpa foto. Lokasi GPS tetap tercatat.</p>
                    @endif
                </section>
            @endif

            <section class="rounded-xl border border-line bg-white p-5" x-data="{ pos: null, err: null, locate() { this.err = null; navigator.geolocation.getCurrentPosition(p => this.pos = { lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy) }, () => this.err = 'Lokasi belum terbaca. Aktifkan GPS dan izinkan akses lokasi.', { enableHighAccuracy: true, timeout: 20000 }) } }">
                <h2 class="mb-2 font-semibold">Lokasi customer</h2>
                @if ($customer->lat !== null)
                    <p class="font-mono text-xs">{{ $customer->lat }}, {{ $customer->lng }}</p>
                    <p class="text-xs text-muted">Radius check-in {{ $radius }} m · <a class="underline" target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps?q={{ $customer->lat }},{{ $customer->lng }}">Lihat peta</a></p>
                @else
                    <p class="text-sm text-red-700">Titik lokasi belum ada, check-in belum bisa dilakukan.</p>
                @endif

                @if ($map)
                    <div x-data="visitMap(@js($map))" class="mt-3">
                        <div x-ref="canvas" class="h-56 w-full overflow-hidden rounded-lg border border-line" role="img" aria-label="Peta lokasi customer dan titik check-in"></div>
                        <p class="mt-1 text-xs text-muted"><span class="text-blue-700">●</span> customer · lingkaran = radius {{ $radius }} m · <span class="text-green-700">●</span> diterima · <span class="text-red-700">●</span> ditolak</p>
                    </div>
                @endif

                @if ($pendingCorrection)
                    <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Pengajuan lokasi menunggu persetujuan.</p>
                @elseif ($canRequestLocation)
                    <form method="POST" action="{{ route('corrections.store', $customer) }}" class="mt-3 flex flex-col gap-2 border-t border-line pt-3">
                        @csrf
                        <input type="hidden" name="lat" :value="pos?.lat">
                        <input type="hidden" name="lng" :value="pos?.lng">
                        <button type="button" @click="locate()" class="min-h-11 rounded-lg border border-line px-3 text-sm font-medium">Pakai lokasi saya sekarang</button>
                        <p x-show="pos" class="font-mono text-xs" x-text="pos ? pos.lat.toFixed(6) + ', ' + pos.lng.toFixed(6) + ' (±' + pos.acc + ' m)' : ''"></p>
                        <p x-show="err" x-text="err" class="text-xs text-red-700"></p>
                        <input name="note" placeholder="Catatan (opsional)" class="h-11 rounded-lg border border-line px-3 text-sm" maxlength="255">
                        <button type="submit" x-show="pos" class="min-h-11 rounded-lg bg-brand-600 px-3 text-sm font-semibold text-white hover:bg-brand-700">Ajukan / simpan lokasi</button>
                    </form>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
