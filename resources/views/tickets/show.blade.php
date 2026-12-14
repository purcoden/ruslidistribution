@extends('layouts.app')

@section('title', $ticket->number)

@section('content')
@php($dur = fn ($s) => \App\Modules\Tickets\Support\Duration::human($s))
@php($tz = config('app.timezone'))
<div class="mx-auto flex max-w-4xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('tickets.index') }}" class="text-sm text-muted underline">← Tiket IT</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $ticket->title }}</h1>
            <p class="font-mono text-sm text-muted">{{ $ticket->number }} · {{ $ticket->categoryLabel() }}@if ($ticket->onsite) · Kunjungan cabang @endif</p>
            <div class="mt-2 flex flex-wrap items-center gap-2"><x-ticket-status :status="$ticket->status" />@if ($ticket->slaBreached())<span class="rounded bg-red-600 px-2 py-0.5 text-xs font-semibold text-white">Melewati SLA</span>@endif @if ($ticket->reopen_count)<span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Dibuka kembali {{ $ticket->reopen_count }}x</span>@endif
            @if (in_array($ticket->priority, ['high', 'urgent']))<span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">{{ $ticket->priorityLabel() }}</span>@endif</div>
        </div>
        @if ($canCancel)
            <form method="POST" action="{{ route('tickets.cancel', $ticket) }}" class="flex flex-wrap items-center gap-2" data-confirm-title="Batalkan tiket ini?" data-confirm-message="Pemohon dan staf IT diberi tahu." data-confirm-ok="Batalkan tiket" data-danger>
                @csrf <input name="reason" required maxlength="250" placeholder="Alasan pembatalan" aria-label="Alasan pembatalan" class="h-11 w-48 rounded-lg border border-line px-3 text-sm">
                <button class="min-h-11 rounded-lg border border-red-300 bg-white px-4 text-sm font-medium text-red-700">Batalkan</button>
            </form>
        @endif
    </header>

    @foreach (['assignee_id', 'reason', 'resolution', 'ticket'] as $field)@error($field)<p class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>@enderror @endforeach

    @if ($canAssign)
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-5">
            <h2 class="font-semibold text-amber-900">{{ $ticket->assignee ? 'Alihkan staf IT' : 'Tugaskan staf IT' }}@if ($ticket->status !== 'open') <span class="text-sm font-normal">(sedang {{ strtolower($ticket->statusLabel()) }}: durasi kerja dijeda dan tiket kembali ke antrean staf baru)</span>@endif</h2>
            <form method="POST" action="{{ route('tickets.assign', $ticket) }}" class="mt-3 flex flex-wrap items-end gap-3" data-confirm-title="Tugaskan staf IT?" data-confirm-message="Staf IT menerima tiket ini." data-confirm-ok="Tugaskan">
                @csrf
                <x-select name="assignee_id" label="Staf IT" required placeholder="Pilih staf IT" :options="$staff->pluck('name', 'id')->all()" :value="$ticket->assignee_id" />
                <button class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Tugaskan</button>
            </form>
        </section>
    @endif

    @if ($canWork && $ticket->isOpen())
        <section class="rounded-xl border border-brand-600/40 bg-brand-50 p-5" aria-label="Pengerjaan">
            @if ($isIt)<a href="{{ route('tickets.work', $ticket) }}" class="mb-3 inline-flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Buka tampilan HP{{ $ticket->onsite ? ' (Tiba di cabang)' : '' }}</a>@endif
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div x-data="{ sec: {{ $ticket->workSeconds($now) }}, run: {{ $ticket->work_started_at ? 'true' : 'false' }},
                        fmt() { const h = Math.floor(this.sec / 3600), m = Math.floor(this.sec % 3600 / 60), s = this.sec % 60; return [h, m, s].map(v => String(v).padStart(2, '0')).join(':'); } }"
                     x-init="if (run) setInterval(() => sec++, 1000)">
                    <div class="text-xs text-muted">Durasi pengerjaan</div>
                    <div class="font-mono text-3xl font-bold tabular-nums" x-text="fmt()">{{ gmdate('H:i:s', $ticket->workSeconds($now)) }}</div>
                    <div class="text-xs text-muted">@if ($ticket->status === 'in_progress')Berjalan@elseif ($ticket->status === 'blocked')Dijeda: terkendala@else Belum dimulai @endif</div>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if (in_array($ticket->status, ['open', 'blocked']))
                        <form method="POST" action="{{ route('tickets.start', $ticket) }}" data-confirm-title="{{ $ticket->status === 'blocked' ? 'Lanjutkan pengerjaan?' : 'Mulai pengerjaan?' }}" data-confirm-message="Durasi pengerjaan mulai dihitung{{ $ticket->assignee_id ? '' : ' dan tiket ini menjadi tugas Anda' }}." data-confirm-ok="{{ $ticket->status === 'blocked' ? 'Lanjutkan' : 'Mulai' }}">
                            @csrf <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">{{ $ticket->status === 'blocked' ? 'Lanjutkan pengerjaan' : 'Mulai pengerjaan' }}</button>
                        </form>
                    @endif
                </div>
            </div>

            @if ($ticket->status === 'in_progress')
                <div class="mt-5 grid gap-4 md:grid-cols-2">
                    <form method="POST" action="{{ route('tickets.block', $ticket) }}" class="flex flex-col gap-2 rounded-lg border border-line bg-white p-4" data-confirm-title="Catat kendala?" data-confirm-message="Durasi pengerjaan dijeda sampai Anda melanjutkan. Pemohon diberi tahu." data-confirm-ok="Catat kendala">
                        @csrf
                        <x-textarea name="reason" label="Ada kendala saat pengerjaan?" rows="3" required placeholder="Mis. menunggu sparepart / vendor / akses dari user" />
                        <button class="min-h-11 self-start rounded-lg border border-red-300 px-4 text-sm font-medium text-red-700">Catat kendala</button>
                    </form>
                    <form method="POST" action="{{ route('tickets.resolve', $ticket) }}" class="flex flex-col gap-2 rounded-lg border border-line bg-white p-4" data-confirm-title="Selesaikan tiket?" data-confirm-message="Durasi pengerjaan berhenti dihitung dan pemohon diberi tahu." data-confirm-ok="Selesaikan">
                        @csrf
                        <x-textarea name="resolution" label="Tindakan / solusi" rows="3" required placeholder="Apa yang dilakukan untuk menyelesaikan kendala" />
                        <button class="min-h-11 self-start rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Selesai pengerjaan</button>
                    </form>
                </div>
            @endif
        </section>
    @endif

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div><div class="text-muted">Pemohon</div>{{ $ticket->requester->name }}@if ($ticket->contact_phone)<div class="text-xs text-muted">{{ $ticket->contact_phone }}</div>@endif</div>
        <div><div class="text-muted">Staf IT</div>{{ $ticket->assignee?->name ?? '—' }}</div>
        <div><div class="text-muted">Cabang</div>{{ $ticket->branch?->name ?? '—' }}</div>
        <div><div class="text-muted">Lokasi / perangkat</div>{{ $ticket->location ?? '—' }}</div>
        <div><div class="text-muted">Dibuat</div>{{ $ticket->created_at->setTimezone($tz)->translatedFormat('j M Y H.i') }}</div>
        <div><div class="text-muted">Mulai dikerjakan</div>{{ $ticket->started_at?->setTimezone($tz)->translatedFormat('j M Y H.i') ?? '—' }}</div>
        <div><div class="text-muted">Selesai</div>{{ $ticket->resolved_at?->setTimezone($tz)->translatedFormat('j M Y H.i') ?? '—' }}</div>
        <div><div class="text-muted">Prioritas</div>{{ $ticket->priorityLabel() }}</div>
        <div class="sm:col-span-2"><div class="text-muted">Target SLA ({{ $ticket->priorityLabel() }})</div>
            <span class="{{ $ticket->responseBreached() ? 'font-semibold text-red-700' : '' }}">Respons {{ $ticket->responseDueAt()->setTimezone($tz)->translatedFormat('j M H.i') }}</span> ·
            <span class="{{ $ticket->resolveBreached() ? 'font-semibold text-red-700' : '' }}">Selesai {{ $ticket->resolveDueAt()->setTimezone($tz)->translatedFormat('j M H.i') }}</span></div>
        @if ($ticket->onsite)
            <div class="sm:col-span-2 lg:col-span-4 rounded-lg bg-blue-50 p-3 text-blue-950"><div class="text-xs font-semibold">Kunjungan ke cabang</div>
                <div class="font-semibold">{{ $ticket->visitBranch?->name ?? '—' }}@if ($ticket->visit_at) · jadwal {{ $ticket->visit_at->setTimezone($tz)->translatedFormat('j M Y H.i') }}@endif</div>
                <div class="text-sm">{{ $ticket->arrived_at ? 'Tiba '.$ticket->arrived_at->setTimezone($tz)->translatedFormat('j M H.i').($ticket->travelSeconds() !== null ? ' · perjalanan '.$dur($ticket->travelSeconds()) : '') : 'Belum tiba di cabang' }}</div></div>
        @endif
        <div class="sm:col-span-2 lg:col-span-4"><div class="text-muted">Penjelasan</div><p class="whitespace-pre-line">{{ $ticket->description }}</p></div>
        @if ($ticket->resolution)<div class="sm:col-span-2 lg:col-span-4 rounded-lg bg-green-50 p-3 text-green-900"><div class="text-xs font-semibold">Solusi</div><p class="whitespace-pre-line">{{ $ticket->resolution }}</p></div>@endif
        @if ($ticket->cancel_reason)<div class="sm:col-span-2 lg:col-span-4 text-red-800">Dibatalkan: {{ $ticket->cancel_reason }}</div>@endif
    </section>

    @if ($ticket->started_at)
        <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Durasi">
            @foreach ([['Waktu respons', $dur($ticket->responseSeconds())], ['Durasi pengerjaan', $dur($ticket->workSeconds($now))], ['Waktu terkendala', $dur($ticket->blockedSeconds($now))], ['Total penyelesaian', $dur($ticket->totalSeconds())]] as [$label, $value])
                <div class="rounded-xl border border-line bg-white p-4"><div class="text-xs text-muted">{{ $label }}</div><div class="mt-1 text-xl font-bold tabular-nums">{{ $value }}</div></div>
            @endforeach
        </section>
    @endif

    @include('tickets.partials.thread', ['ticket' => $ticket, 'canComment' => $canComment, 'canReopen' => $canReopen])
</div>
@endsection
