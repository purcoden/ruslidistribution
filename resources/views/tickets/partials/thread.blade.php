@php($tz = config('app.timezone'))
@php($dur = fn ($s) => \App\Modules\Tickets\Support\Duration::human($s))
@foreach (['body', 'attachments', 'attachments.0', 'attachments.1', 'attachments.2'] as $field)@error($field)<p class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>@enderror @endforeach

@if ($canReopen)
    <section class="rounded-xl border border-amber-300 bg-amber-50 p-4">
        <h2 class="font-semibold text-amber-900">Kendala muncul lagi?</h2>
        <p class="text-sm text-amber-900">Tiket ini sudah selesai. Buka kembali agar tim IT menanganinya lagi; durasi kerja sebelumnya tetap terhitung.</p>
        <form method="POST" action="{{ route('tickets.reopen', $ticket) }}" class="mt-3 flex flex-wrap items-end gap-3" data-confirm-title="Buka kembali tiket?" data-confirm-message="Tiket masuk antrean tim IT lagi." data-confirm-ok="Buka kembali">
            @csrf
            <label class="flex min-w-60 flex-1 flex-col gap-1.5 text-sm font-medium">Alasan<input name="reason" required maxlength="1000" placeholder="Mis. wifi putus lagi sejak siang" class="h-11 rounded-lg border border-line bg-white px-3 text-base font-normal"></label>
            <button class="min-h-11 rounded-lg bg-amber-600 px-4 font-semibold text-white hover:bg-amber-700">Buka kembali</button>
        </form>
    </section>
@endif

<section class="rounded-xl border border-line bg-white p-5">
    <h2 class="mb-3 font-semibold">Riwayat & komentar</h2>
    <ol class="flex flex-col gap-3 text-sm">
        @foreach ($ticket->events as $e)
            <li class="flex flex-wrap items-baseline justify-between gap-2 {{ $e->type === 'comment' ? 'rounded-lg bg-canvas/70 p-3' : '' }}">
                <div class="min-w-0 flex-1">
                    <span class="font-medium {{ in_array($e->type, ['blocked']) ? 'text-red-700' : (in_array($e->type, ['reopened']) ? 'text-amber-800' : '') }}">{{ $e->label() }}</span> <span class="text-muted">· {{ $e->user?->name }}</span>
                    @if ($e->note)<p class="mt-0.5 whitespace-pre-line {{ $e->type === 'comment' ? 'text-ink' : 'text-muted' }}">{{ $e->note }}</p>@endif
                    @if ($e->attachments->isNotEmpty())
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($e->attachments as $a)
                                @if ($a->isImage())
                                    <a href="{{ route('tickets.file', $a->id) }}" target="_blank" rel="noopener" title="{{ $a->original_name }}"><img src="{{ route('tickets.file', $a->id) }}" alt="Lampiran {{ $a->original_name }}" loading="lazy" class="h-24 rounded-lg border border-line object-cover"></a>
                                @else
                                    <a href="{{ route('tickets.file', $a->id) }}" class="flex min-h-11 items-center gap-2 rounded-lg border border-line bg-white px-3 text-xs font-medium hover:bg-canvas"><span aria-hidden="true">📄</span>{{ $a->original_name }}</a>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
                <span class="font-mono text-xs text-muted">{{ $e->occurred_at->setTimezone($tz)->format('d/m H:i') }}</span>
            </li>
        @endforeach
    </ol>

    @if ($canComment)
        <form method="POST" action="{{ route('tickets.comment', $ticket) }}" enctype="multipart/form-data" class="mt-4 flex flex-col gap-2 border-t border-line pt-4" data-confirm-title="Kirim komentar?" data-confirm-message="Pemohon dan tim IT diberi tahu." data-confirm-ok="Kirim">
            @csrf
            <x-textarea name="body" label="Tulis komentar" rows="2" placeholder="Informasi tambahan, pertanyaan, atau update untuk tiket ini" />
            <div class="flex flex-wrap items-center justify-between gap-2">
                <input name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.pdf" aria-label="Lampiran komentar" class="max-w-full text-sm file:mr-3 file:min-h-11 file:rounded-lg file:border file:border-line file:bg-white file:px-3">
                <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Kirim komentar</button>
            </div>
            <p class="text-xs text-muted">Lampiran opsional: maksimal {{ config('tickets.attachments.max') }} berkas JPG, PNG, atau PDF, {{ (int) (config('tickets.attachments.max_kb') / 1024) }} MB per berkas.</p>
        </form>
    @endif
</section>
