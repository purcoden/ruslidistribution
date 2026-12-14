@extends('layouts.app')

@section('title', $task->number)

@section('content')
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('messenger.index') }}" class="text-sm text-muted underline">← Messenger</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $task->title }}</h1>
            <p class="font-mono text-sm text-muted">{{ $task->number }} · {{ $task->kindLabel() }}@if ($task->parent) · jadwal ulang dari <a class="underline" href="{{ route('messenger.show', $task->parent) }}">{{ $task->parent->number }}</a>@endif</p>
            <div class="mt-2 flex flex-wrap items-center gap-2"><x-messenger-status :status="$task->status" />@if ($task->priority === 'urgent')<span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">Mendesak</span>@endif @if ($task->isLate())<span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">Terlambat</span>@endif</div>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('messenger.create')<a href="{{ route('messenger.create', ['copy' => $task->id]) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Buat lagi dari tugas ini</a>@endcan
            @if ($canCancel)
                <form method="POST" action="{{ route('messenger.cancel', $task) }}" class="flex flex-wrap items-center gap-2" data-confirm-title="Batalkan tugas ini?" data-confirm-message="Messenger dan peminta diberi tahu." data-confirm-ok="Batalkan" data-danger>
                    @csrf <input name="reason" required maxlength="250" placeholder="Alasan pembatalan" aria-label="Alasan pembatalan" class="h-11 w-48 rounded-lg border border-line px-3 text-sm">
                    <button class="min-h-11 rounded-lg border border-red-300 bg-white px-4 text-sm font-medium text-red-700">Batalkan</button>
                </form>
            @endif
        </div>
    </header>

    @error('assignee_id')<p class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>@enderror
    @error('reason')<p class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>@enderror

    @if ($canAssign)
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-5">
            <h2 class="font-semibold text-amber-900">{{ $task->assignee ? 'Alihkan messenger' : 'Pilih messenger' }}</h2>
            <form method="POST" action="{{ route('messenger.assign', $task) }}" class="mt-3 flex flex-wrap items-end gap-3" data-confirm-title="Tugaskan messenger?" data-confirm-message="Messenger menerima tugas ini di HP-nya." data-confirm-ok="Tugaskan">
                @csrf
                <x-select name="assignee_id" label="Messenger" required placeholder="Pilih messenger" :options="$messengers->pluck('name', 'id')->all()" :value="$task->assignee_id" />
                <button class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Tugaskan</button>
            </form>
            @if ($messengers->isEmpty())<p class="mt-2 text-sm text-amber-900">Belum ada messenger aktif. Buat pengguna dengan role Messenger di menu Pengguna.</p>@endif
        </section>
    @endif

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div><div class="text-muted">Peminta</div>{{ $task->requester->name }}</div>
        <div><div class="text-muted">Messenger</div>{{ $task->assignee?->name ?? '—' }}</div>
        <div><div class="text-muted">Cabang</div>{{ $task->branch?->name ?? '—' }}</div>
        <div><div class="text-muted">Tenggat</div>{{ $task->due_at?->translatedFormat('l, j M Y H.i') ?? '—' }}</div>
        @if ($task->notes)<div class="sm:col-span-2 lg:col-span-4"><div class="text-muted">Catatan</div><p class="whitespace-pre-line">{{ $task->notes }}</p></div>@endif
        @if ($task->cancel_reason)<div class="sm:col-span-2 lg:col-span-4 text-red-800">Dibatalkan: {{ $task->cancel_reason }}</div>@endif
    </section>

    <section class="flex flex-col gap-3" aria-label="Tujuan">
        @foreach ($task->stops as $stop)
            <article class="rounded-xl border border-line bg-white p-5">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div><div class="text-xs text-muted">Tujuan {{ $stop->seq }}</div><h2 class="font-semibold">{{ $stop->name }}</h2>
                        <p class="text-sm text-muted">{{ $stop->address }}@if ($stop->pic_name) · PIC {{ $stop->pic_name }} {{ $stop->pic_phone }}@endif</p></div>
                    <span @class(['rounded px-2 py-0.5 text-xs font-semibold', 'bg-green-100 text-green-800' => $stop->status === 'done', 'bg-red-100 text-red-800' => $stop->status === 'failed', 'bg-brand-50 text-brand-700' => $stop->status === 'arrived', 'bg-canvas text-muted' => $stop->status === 'pending'])>{{ $stop->statusLabel() }}</span>
                </div>
                @if ($stop->items)<p class="mt-2 whitespace-pre-line text-sm">{{ $stop->items }}</p>@endif
                <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-3">
                    <div><dt class="text-muted">Tiba</dt><dd>{{ $stop->arrived_at?->setTimezone(config('app.timezone'))->translatedFormat('j M H.i') ?? '—' }}</dd></div>
                    <div><dt class="text-muted">Selesai</dt><dd>{{ $stop->finished_at?->setTimezone(config('app.timezone'))->translatedFormat('j M H.i') ?? '—' }}</dd></div>
                    <div><dt class="text-muted">Penerima</dt><dd>{{ $stop->receiver_name ?? '—' }}</dd></div>
                </dl>
                @if ($stop->fail_reason)<p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">Gagal: {{ $stop->fail_reason }}</p>@endif
                @if ($stop->proof_incomplete)<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">Bukti belum lengkap: foto tidak terkirim.</p>@endif
                @if ($stop->photo_path || $stop->signature_path)
                    <div class="mt-3 flex flex-wrap gap-3">
                        @if ($stop->photo_path)<a href="{{ route('messenger.stop.photo', $stop) }}" target="_blank" rel="noopener"><img src="{{ route('messenger.stop.photo', $stop) }}" alt="Foto bukti {{ $stop->name }}" loading="lazy" class="h-28 rounded-lg border border-line"></a>@endif
                        @if ($stop->signature_path)<img src="{{ route('messenger.stop.signature', $stop) }}" alt="Tanda tangan {{ $stop->receiver_name }}" loading="lazy" class="h-28 rounded-lg border border-line bg-white">@endif
                    </div>
                @endif
            </article>
        @endforeach
    </section>

    @if ($children->isNotEmpty())
        <section class="rounded-xl border border-line bg-white p-5 text-sm"><h2 class="mb-2 font-semibold">Jadwal ulang</h2>
            @foreach ($children as $child)<a class="block hover:underline" href="{{ route('messenger.show', $child) }}">{{ $child->number }} · {{ $child->due_at?->translatedFormat('j M H.i') }} · {{ \App\Modules\Messenger\Models\MessengerTask::STATUSES[$child->status] ?? $child->status }}</a>@endforeach
        </section>
    @endif

    <section class="rounded-xl border border-line bg-white p-5">
        <h2 class="mb-3 font-semibold">Riwayat checkpoint</h2>
        <ol class="flex flex-col gap-2 text-sm">
            @forelse ($task->events as $e)
                <li class="flex flex-wrap items-baseline justify-between gap-2"><span><span class="font-medium">{{ ['arrive' => 'Tiba', 'finish' => 'Selesai', 'fail' => 'Gagal', 'return' => 'Kembali ke kantor'][$e->type] }}</span>@if ($e->stop_id) · {{ $task->stops->firstWhere('id', $e->stop_id)?->name }}@endif @if ($e->offline)<span class="rounded bg-amber-100 px-1.5 text-xs text-amber-900">dikirim setelah offline</span>@endif</span>
                    <span class="font-mono text-xs text-muted">{{ $e->occurred_at->setTimezone(config('app.timezone'))->format('d/m H:i') }} · {{ number_format($e->lat, 5) }}, {{ number_format($e->lng, 5) }}@if ($e->accuracy_m) · ±{{ $e->accuracy_m }} m @endif</span></li>
            @empty
                <li class="text-muted">Belum ada checkpoint.</li>
            @endforelse
        </ol>
    </section>
</div>
@endsection
