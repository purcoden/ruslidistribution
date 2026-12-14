@extends('layouts.field')

@section('title', $ticket->number)
@section('back', route('tickets.my'))

@section('content')
@php($dur = fn ($s) => \App\Modules\Tickets\Support\Duration::human($s))
@php($tz = config('app.timezone'))
<div class="flex flex-col gap-4">
    <header>
        <h1 class="text-xl font-bold leading-snug">{{ $ticket->title }}</h1>
        <p class="font-mono text-xs text-muted">{{ $ticket->number }} · {{ $ticket->categoryLabel() }} · {{ $activeCompany->name }}</p>
        <div class="mt-2 flex flex-wrap items-center gap-2"><x-ticket-status :status="$ticket->status" />@if (in_array($ticket->priority, ['high', 'urgent']))<span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">{{ $ticket->priorityLabel() }}</span>@endif @if ($ticket->onsite)<span class="rounded bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-900">Kunjungan cabang</span>@endif</div>
    </header>

    @foreach (['assignee_id', 'reason', 'resolution', 'ticket', 'lat'] as $field)@error($field)<p class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>@enderror @endforeach

    <section class="rounded-2xl border border-line bg-white p-4 text-sm">
        <div class="flex items-start justify-between gap-3">
            <div><div class="text-xs text-muted">Pemohon</div><div class="font-medium">{{ $ticket->requester->name }}</div></div>
            @if ($ticket->contact_phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $ticket->contact_phone) }}" class="flex min-h-11 items-center rounded-lg border border-line px-4 font-medium">Telepon</a>@endif
        </div>
        @if ($ticket->location)<div class="mt-3"><div class="text-xs text-muted">Lokasi / perangkat</div>{{ $ticket->location }}</div>@endif
        <div class="mt-3"><div class="text-xs text-muted">Penjelasan</div><p class="whitespace-pre-line">{{ $ticket->description }}</p></div>
        <div class="mt-3 text-xs text-muted">Dibuat {{ $ticket->created_at->setTimezone($tz)->translatedFormat('j M Y H.i') }}</div>
    </section>

    @if ($ticket->onsite)
        <section class="rounded-2xl border border-blue-300 bg-blue-50 p-4 text-sm" aria-label="Kunjungan cabang"
                 x-data="ticketArrive(@js(['url' => route('tickets.arrive', $ticket->id), 'label' => $ticket->visitBranch?->name ?? 'cabang', 'arrived' => (bool) $ticket->arrived_at]))">
            <div class="text-xs font-semibold text-blue-900">Kunjungan ke cabang</div>
            <div class="text-lg font-bold">{{ $ticket->visitBranch?->name ?? '—' }}</div>
            @if ($ticket->visit_at)<div class="text-muted">Jadwal {{ $ticket->visit_at->setTimezone($tz)->translatedFormat('l, j M H.i') }}</div>@endif
            @if ($ticket->arrived_at)
                <p class="mt-2 font-semibold text-green-800">Tiba di cabang pukul {{ $ticket->arrived_at->setTimezone($tz)->format('H.i') }}@if ($ticket->started_at) · perjalanan {{ $dur((int) $ticket->started_at->diffInSeconds($ticket->arrived_at, true)) }}@endif</p>
            @elseif ($canWork && $ticket->status === 'in_progress')
                <template x-if="arrived"><p class="mt-2 font-semibold text-green-800">Tiba tercatat. Menunggu terkirim.</p></template>
                <template x-if="!arrived">
                    <div class="mt-3">
                        <button type="button" @click="arrive()" class="min-h-14 w-full rounded-xl bg-blue-700 text-base font-semibold text-white active:bg-blue-800">Tiba di cabang</button>
                        <p class="mt-2 text-xs" :class="position ? 'text-green-800' : 'text-muted'" x-text="position ? 'Lokasi terbaca (±' + Math.round(position.accuracy) + ' m)' : (gpsError || 'Membaca lokasi…')"></p>
                    </div>
                </template>
            @elseif ($canWork)
                <p class="mt-2 text-muted">Tekan Berangkat dulu. Setelah itu tombol Tiba di cabang muncul.</p>
            @endif
        </section>
    @endif

    @if ($canWork && $ticket->isOpen())
        <section class="rounded-2xl border border-brand-600/40 bg-brand-50 p-4" aria-label="Pengerjaan">
            <div x-data="{ sec: {{ $ticket->workSeconds($now) }}, run: {{ $ticket->work_started_at ? 'true' : 'false' }},
                    fmt() { const h = Math.floor(this.sec / 3600), m = Math.floor(this.sec % 3600 / 60), s = this.sec % 60; return [h, m, s].map(v => String(v).padStart(2, '0')).join(':'); } }"
                 x-init="if (run) setInterval(() => sec++, 1000)">
                <div class="text-xs text-muted">Durasi pengerjaan</div>
                <div class="font-mono text-4xl font-bold tabular-nums" x-text="fmt()">{{ gmdate('H:i:s', $ticket->workSeconds($now)) }}</div>
                <div class="text-xs text-muted">@if ($ticket->status === 'in_progress')Berjalan@elseif ($ticket->status === 'blocked')Dijeda: terkendala@else Belum dimulai @endif</div>
            </div>

            @if (in_array($ticket->status, ['open', 'blocked']))
                <form method="POST" action="{{ route('tickets.work.start', $ticket->id) }}" class="mt-4" data-confirm-title="{{ $ticket->status === 'blocked' ? 'Lanjutkan pengerjaan?' : ($ticket->onsite ? 'Berangkat ke cabang?' : 'Mulai pengerjaan?') }}" data-confirm-message="Durasi pengerjaan mulai dihitung{{ $ticket->assignee_id ? '' : ' dan tiket ini menjadi tugas Anda' }}." data-confirm-ok="{{ $ticket->status === 'blocked' ? 'Lanjutkan' : ($ticket->onsite ? 'Berangkat' : 'Mulai') }}">
                    @csrf
                    <button class="min-h-14 w-full rounded-xl bg-brand-600 text-base font-semibold text-white active:bg-brand-700">{{ $ticket->status === 'blocked' ? 'Lanjutkan pengerjaan' : ($ticket->onsite ? 'Berangkat / mulai' : 'Mulai pengerjaan') }}</button>
                </form>
            @endif

            @if ($ticket->status === 'in_progress')
                <form method="POST" action="{{ route('tickets.work.resolve', $ticket->id) }}" class="mt-4 flex flex-col gap-2" data-confirm-title="Selesaikan tiket?" data-confirm-message="Durasi pengerjaan berhenti dihitung dan pemohon diberi tahu." data-confirm-ok="Selesaikan">
                    @csrf
                    <x-textarea name="resolution" label="Tindakan / solusi" rows="3" required placeholder="Apa yang dilakukan untuk menyelesaikan kendala" />
                    <button class="min-h-14 rounded-xl bg-brand-600 text-base font-semibold text-white active:bg-brand-700">Selesai pengerjaan</button>
                </form>
                <form method="POST" action="{{ route('tickets.work.block', $ticket->id) }}" class="mt-4 flex flex-col gap-2 border-t border-brand-600/20 pt-4" data-confirm-title="Catat kendala?" data-confirm-message="Durasi pengerjaan dijeda sampai Anda melanjutkan. Pemohon diberi tahu." data-confirm-ok="Catat kendala">
                    @csrf
                    <x-textarea name="reason" label="Ada kendala saat pengerjaan?" rows="2" required placeholder="Mis. menunggu sparepart / vendor / akses dari user" />
                    <button class="min-h-12 rounded-xl border border-red-300 bg-white font-medium text-red-700">Catat kendala</button>
                </form>
            @endif
        </section>
    @elseif ($canWork === false && $ticket->status === 'open' && ! $ticket->assignee_id)
        <p class="rounded-xl border border-line bg-white p-4 text-sm text-muted">Anda tidak punya izin mengerjakan tiket ini.</p>
    @endif

    @if ($ticket->started_at)
        <section class="grid grid-cols-2 gap-3" aria-label="Durasi">
            @foreach ([['Respons', $dur($ticket->responseSeconds())], ['Durasi kerja', $dur($ticket->workSeconds($now))], ['Terkendala', $dur($ticket->blockedSeconds($now))], ['Total', $dur($ticket->totalSeconds())]] as [$label, $value])
                <div class="rounded-xl border border-line bg-white p-3"><div class="text-xs text-muted">{{ $label }}</div><div class="font-bold tabular-nums">{{ $value }}</div></div>
            @endforeach
        </section>
    @endif

    @if ($ticket->resolution)<section class="rounded-2xl bg-green-50 p-4 text-sm text-green-900"><div class="text-xs font-semibold">Solusi</div><p class="whitespace-pre-line">{{ $ticket->resolution }}</p></section>@endif

    @include('tickets.partials.thread', ['ticket' => $ticket, 'canComment' => $canComment, 'canReopen' => $canReopen])
    <a href="{{ route('tickets.show', $ticket) }}" class="flex min-h-12 items-center justify-center rounded-xl border border-line bg-white text-sm font-medium">Buka tampilan lengkap</a>
</div>
@endsection
