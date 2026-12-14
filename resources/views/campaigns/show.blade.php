@extends('layouts.app')

@section('title', $campaign->name)

@section('content')
@php($status = $campaign->status->value)
<div class="mx-auto flex max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('campaigns.index') }}" class="text-sm text-muted underline">← Campaign</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $campaign->name }}</h1>
            <p class="text-muted">{{ $campaign->channel->label() }} · {{ $campaign->owner->name }}@if ($campaign->waNumber) · {{ $campaign->waNumber->label }}@endif</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <x-campaign-badge :status="$campaign->status" />
                @if ($campaign->scheduled_at)<span class="text-xs text-muted">Kirim {{ $campaign->scheduled_at->translatedFormat('l, j F Y H.i') }}</span>@endif
            </div>
        </div>
        @if ($can['manage'])
            <div class="flex flex-wrap gap-2">
                @if ($campaign->canEditContent())
                    <a href="{{ route('campaigns.edit', $campaign) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Ubah</a>
                    @if ($campaign->channel->value === 'email')
                        <form method="POST" action="{{ route('campaigns.test', $campaign) }}">@csrf<button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-medium">Kirim tes ke saya</button></form>
                    @endif
                @endif
                @if (in_array($status, ['scheduled', 'sending']))
                    <form method="POST" action="{{ route('campaigns.pause', $campaign) }}">@csrf<button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-medium">Jeda</button></form>
                @endif
                @if ($status === 'paused')
                    <form method="POST" action="{{ route('campaigns.resume', $campaign) }}">@csrf<button class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white">Lanjutkan</button></form>
                @endif
                @if (! $campaign->status->isFinal())
                    <form method="POST" action="{{ route('campaigns.cancel', $campaign) }}" data-confirm-title="Batalkan campaign ini?" data-confirm-message="Penerima yang belum dikirimi dilewati." data-confirm-ok="Ya, batalkan" data-danger>@csrf<button class="min-h-11 rounded-lg border border-red-300 bg-white px-4 text-sm font-medium text-red-700">Batalkan</button></form>
                @endif
                @if ($funnel['failed'] > 0 && in_array($status, ['sending', 'completed', 'paused']))
                    <form method="POST" action="{{ route('campaigns.retry', $campaign) }}">@csrf<button class="min-h-11 rounded-lg border border-line bg-white px-4 text-sm font-medium">Kirim ulang {{ $funnel['failed'] }} yang gagal</button></form>
                @endif
                @if ($campaign->isEditable())
                    <form method="POST" action="{{ route('campaigns.destroy', $campaign) }}" data-confirm-title="Hapus draft ini?" data-confirm-ok="Hapus" data-danger>@csrf @method('DELETE')<button class="min-h-11 rounded-lg border border-red-300 bg-white px-4 text-sm font-medium text-red-700">Hapus</button></form>
                @endif
            </div>
        @endif
    </header>

    @if ($campaign->contentLockAt())
        <p class="rounded-lg border border-line bg-white px-4 py-3 text-sm text-muted">{{ $campaign->canEditContent() ? 'Isi email masih bisa diubah sampai '.$campaign->contentLockAt()->translatedFormat('l, j M H.i').' (1 jam sebelum kirim).' : 'Isi email terkunci sejak '.$campaign->contentLockAt()->translatedFormat('j M H.i').' (1 jam sebelum waktu kirim).' }}</p>
    @endif

    @if ($campaign->approval_note && $status === 'draft')
        <p class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">Dikembalikan approver: {{ $campaign->approval_note }}</p>
    @endif

    @if ($status === 'pending_approval' && $can['approve'])
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-5">
            <h2 class="font-semibold text-amber-900">Menunggu persetujuan · {{ $funnel['total'] }} penerima · kirim {{ $campaign->scheduled_at->translatedFormat('j M Y H.i') }}</h2>
            <form method="POST" action="{{ route('campaigns.approval', $campaign) }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf @method('PATCH')
                <x-field name="note" label="Catatan (wajib bila menolak)" class="min-w-64 flex-1" />
                <button name="decision" value="reject" class="min-h-11 rounded-lg border border-line bg-white px-4 font-medium">Kembalikan</button>
                <button name="decision" value="approve" class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Setujui</button>
            </form>
        </section>
    @elseif ($status === 'pending_approval')
        <p class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">Menunggu approval supervisor/manager sebelum dikirim.</p>
    @endif

    @if ($campaign->isEditable() && $can['manage'])
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="font-semibold">Jadwalkan kirim otomatis</h2>
            <p class="mt-1 text-sm text-muted">Audiens saat ini: <strong>{{ $audienceCount }} penerima</strong>. Daftar dibekukan saat dijadwalkan.
                Batas kirim {{ $quota['cap'] }}/hari per sales; sisa hari ini {{ $quota['left'] }}. Kelebihan dilanjutkan keesokan hari.</p>
            <form method="POST" action="{{ route('campaigns.schedule', $campaign) }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf
                <x-field name="date" label="Tanggal" type="date" required :min="now()->format('Y-m-d')" :value="now()->addDay()->format('Y-m-d')" />
                <x-field name="time" label="Jam" type="time" required value="09:00" />
                <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Jadwalkan</button>
            </form>
        </section>
    @endif

    @if ($funnel['total'] > 0)
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Hasil</h2>
            <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4 lg:grid-cols-7">
                @foreach ([['Penerima', $funnel['total']], ['Terkirim', $funnel['sent']], ['Sampai', $funnel['delivered']], [$campaign->channel->value === 'email' ? 'Dibuka' : 'Dibaca', $funnel['read']], ['Dibalas', $funnel['replied']], ['Gagal', $funnel['failed']], ['Antre', $funnel['waiting']]] as [$label, $value])
                    <div class="rounded-lg border border-line p-3"><dt class="text-xs text-muted">{{ $label }}</dt><dd class="text-xl font-bold">{{ $value }}</dd>
                        @if ($label !== 'Penerima' && $label !== 'Antre' && $funnel['total'] > 0)<dd class="text-xs text-muted">{{ round($value / $funnel['total'] * 100) }}%</dd>@endif</div>
                @endforeach
            </dl>
            @if ($campaign->channel->value === 'email')<p class="mt-3 text-xs text-muted">Angka “Dibuka” dari piksel pelacak; klien email yang memblokir gambar tidak terhitung, jadi anggap sebagai batas bawah. Balasan email ditandai manual.</p>@endif
        </section>
    @endif

    @if ($checks)
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Pemeriksaan sebelum kirim</h2>
            <ul class="grid gap-2 text-sm sm:grid-cols-2">
                @foreach ($checks as $check)
                    <li class="flex items-start gap-2"><span @class(['mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full text-xs font-bold', 'bg-green-100 text-green-800' => $check['ok'], 'bg-amber-100 text-amber-900' => ! $check['ok']]) aria-hidden="true">{{ $check['ok'] ? '✓' : '!' }}</span><span class="sr-only">{{ $check['ok'] ? 'Lolos:' : 'Perhatikan:' }}</span>{{ $check['text'] }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($domainHealth)
        <section class="rounded-xl border border-line bg-white p-5" aria-label="Kesehatan domain pengirim">
            <h2 class="mb-3 font-semibold">Kesehatan domain pengirim</h2>
            <dl class="grid gap-2 text-sm sm:grid-cols-2">
                @foreach ($domainHealth as $d)
                    <div class="flex items-start gap-2"><span @class(['mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full text-xs font-bold', 'bg-green-100 text-green-800' => $d['status'] === 'ok', 'bg-amber-100 text-amber-900' => $d['status'] === 'warn', 'bg-canvas text-muted' => $d['status'] === 'unknown']) aria-hidden="true">{{ ['ok' => '✓', 'warn' => '!', 'unknown' => '?'][$d['status']] }}</span><div><dt class="font-medium">{{ $d['label'] }}</dt><dd class="text-muted">{{ $d['detail'] }}</dd></div></div>
                @endforeach
            </dl>
        </section>
    @endif

    @if ($hasPreview)
        <section class="rounded-xl border border-line bg-white p-5" x-data="{ device: 'desktop' }">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">Pratinjau isi</h2>
                <div class="flex gap-1 text-sm" role="group" aria-label="Ukuran pratinjau">
                    <button type="button" @click="device = 'desktop'" :class="device === 'desktop' ? 'bg-brand-900 text-white' : 'border border-line'" class="min-h-9 rounded-full px-3">Desktop</button>
                    <button type="button" @click="device = 'mobile'" :class="device === 'mobile' ? 'bg-brand-900 text-white' : 'border border-line'" class="min-h-9 rounded-full px-3">Mobile</button>
                </div>
            </div>
            <p class="mb-2 text-sm text-muted">Subjek: @foreach ($campaign->subject_variants ?? [] as $s)<span class="mr-2 rounded bg-canvas px-2 py-0.5">{{ $s }}</span>@endforeach</p>
            <div class="flex justify-center overflow-hidden rounded-lg border border-line bg-canvas">
                <iframe src="{{ route('campaigns.preview.saved', $campaign) }}" title="Pratinjau email" loading="lazy" class="h-[36rem] border-0 bg-white transition-all" :class="device === 'mobile' ? 'w-[375px] max-w-full' : 'w-full'"></iframe>
            </div>
            @if ($can['manage'] && $campaign->blocks)
                <form method="POST" action="{{ route('campaigns.template.store', $campaign) }}" class="mt-3 flex flex-wrap items-end gap-2">
                    @csrf
                    <x-field name="name" label="Simpan sebagai template baru" maxlength="120" class="min-w-64 flex-1" />
                    <button class="min-h-11 rounded-lg border border-line px-4 text-sm font-medium">Simpan template</button>
                </form>
            @endif
        </section>
    @endif

    @if ($engaged->isNotEmpty())
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Paling terlibat</h2>
            <ul class="divide-y divide-line text-sm">
                @foreach ($engaged as $e)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <div class="min-w-0"><div class="font-medium">{{ $e['recipient']->customer->name }}</div><div class="text-xs text-muted">{{ $e['recipient']->name }}</div></div>
                        <div class="flex flex-wrap gap-1 text-xs">
                            @if ($e['recipient']->replied_at)<span class="rounded bg-brand-50 px-2 py-0.5 font-semibold text-brand-700">Membalas</span>@endif
                            @if ($e['clicks'])<span class="rounded bg-blue-50 px-2 py-0.5 font-semibold text-blue-800">{{ $e['clicks'] }} klik</span>@endif
                            @if ($e['recipient']->read_at)<span class="rounded bg-canvas px-2 py-0.5 font-semibold">Membuka</span>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($links->isNotEmpty())
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Tautan yang diklik <span class="text-sm font-normal text-muted">· {{ $clicked }} penerima mengklik</span></h2>
            <ul class="divide-y divide-line text-sm">
                @foreach ($links as $l)
                    <li class="flex items-center justify-between gap-3 py-2"><span class="min-w-0 truncate font-mono text-xs">{{ $l->url }}</span><span class="shrink-0 tabular-nums">{{ $l->n }} klik · {{ $l->people }} orang</span></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($funnel['total'] > 0)
        <section class="rounded-xl border border-line bg-white">
            <div class="flex flex-wrap gap-2 border-b border-line p-3 text-sm">
                <a href="{{ route('campaigns.show', $campaign) }}" @class(['rounded-full border px-3 py-1', 'border-brand-900 bg-brand-900 text-white' => ! $filter, 'border-line' => $filter])>Semua</a>
                @foreach ($statuses as $s)<a href="{{ route('campaigns.show', [$campaign, 'status' => $s->value]) }}" @class(['rounded-full border px-3 py-1', 'border-brand-900 bg-brand-900 text-white' => $filter === $s->value, 'border-line' => $filter !== $s->value])>{{ $s->label() }}</a>@endforeach
            </div>
            <ul class="divide-y divide-line">
                @foreach ($recipients as $r)
                    <li class="flex flex-wrap items-center gap-3 p-3 text-sm">
                        <div class="min-w-0 flex-1"><div class="font-medium">{{ $r->name }} <span class="text-muted">· {{ $r->customer->name }}</span></div><div class="font-mono text-xs text-muted">{{ $r->address }}@if ($r->error) · {{ $r->error }}@endif</div></div>
                        <span class="rounded bg-canvas px-2 py-0.5 text-xs font-semibold">{{ $r->status->label() }}</span>
                        @if ($campaign->channel->value === 'email' && $can['manage'] && in_array($r->status->value, ['sent', 'delivered', 'read']))
                            <form method="POST" action="{{ route('campaigns.recipients.replied', [$campaign, $r]) }}">@csrf @method('PATCH')<button class="min-h-10 rounded-lg border border-line px-3 text-xs">Tandai dibalas</button></form>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="p-3">{{ $recipients->links() }}</div>
        </section>
    @endif
</div>
@endsection
