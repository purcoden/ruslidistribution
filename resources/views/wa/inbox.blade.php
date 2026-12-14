@extends('layouts.app')

@section('title', 'WhatsApp Inbox')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">WhatsApp Inbox</h1>
        <p class="text-muted">Balasan customer atas blast WhatsApp</p>
    </header>

    <x-section-tabs group="whatsapp" active="wa-inbox.index" />

    <nav class="flex gap-2" aria-label="Status balasan">
        @foreach (['open' => 'Belum ditangani', 'done' => 'Selesai'] as $key => $label)
            <a href="{{ route('wa-inbox.index', ['tab' => $key]) }}" @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $tab === $key, 'border-line bg-white' => $tab !== $key])>{{ $label }} · {{ $counts[$key] }}</a>
        @endforeach
    </nav>

    <div class="grid gap-5 lg:grid-cols-5">
        <section @class(['rounded-xl border border-line bg-white lg:col-span-2', 'hidden lg:block' => $selected])>
            <ul class="divide-y divide-line">
                @forelse ($messages as $message)
                    <li>
                        <a href="{{ route('wa-inbox.index', ['tab' => $tab, 'm' => $message->id]) }}" @class(['block p-4 text-sm hover:bg-canvas', 'bg-brand-50' => $selected?->id === $message->id])>
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 font-semibold">
                                    <span class="block truncate">{{ $message->customer?->name ?? 'Nomor tidak dikenal' }}</span>
                                    <span class="block truncate text-xs font-normal text-muted">{{ $message->contact?->name }} +{{ $message->from_e164 }}</span>
                                </div>
                                <span class="shrink-0 text-xs text-muted">{{ $message->received_at->diffForHumans(short: true) }}</span>
                            </div>
                            <p class="mt-1 line-clamp-2 text-muted">{{ $message->body }}</p>
                        </a>
                    </li>
                @empty
                    <li class="p-10 text-center text-sm text-muted">Tidak ada pesan.</li>
                @endforelse
            </ul>
        </section>

        <section @class(['rounded-xl border border-line bg-white lg:col-span-3', 'hidden lg:flex lg:items-center lg:justify-center' => ! $selected]) aria-label="Percakapan">
            @if (! $selected)
                <p class="p-10 text-sm text-muted">Pilih percakapan di sebelah kiri.</p>
            @else
                <div class="flex w-full flex-col">
                    <header class="flex flex-wrap items-start justify-between gap-3 border-b border-line p-4">
                        <div class="min-w-0">
                            <a href="{{ route('wa-inbox.index', ['tab' => $tab]) }}" class="text-xs text-muted underline lg:hidden">← Daftar</a>
                            <h2 class="font-semibold">
                                @if ($selected->customer)<a class="hover:underline" href="{{ route('customers.show', $selected->customer) }}">{{ $selected->customer->name }}</a>@else Nomor tidak dikenal @endif
                            </h2>
                            <p class="font-mono text-xs text-muted">{{ $selected->contact?->name }} +{{ $selected->from_e164 }} · ke {{ $selected->waNumber->label }}</p>
                        </div>
                        @if ($canHandle)
                            <div class="flex flex-wrap gap-2">
                                @if ($selected->customer_id && $canQuote)
                                    <a href="{{ route('quotations.create', ['customer_id' => $selected->customer_id]) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-3 text-sm font-semibold text-white hover:bg-brand-700">Buat quotation</a>
                                @endif
                                @if ($selected->customer_id)
                                    <a href="{{ route('rate-inquiries.create', ['wa_message' => $selected->id]) }}" class="flex min-h-11 items-center rounded-lg border border-line px-3 text-sm font-medium">Catat sebagai Rate Inquiry</a>
                                @endif
                                <form method="POST" action="{{ route('wa-inbox.handle', $selected) }}">@csrf @method('PATCH')<button class="min-h-11 rounded-lg border border-line px-3 text-sm font-medium">{{ $selected->handled_at ? 'Buka lagi' : 'Tandai selesai' }}</button></form>
                            </div>
                        @endif
                    </header>

                    @if ($inquiry)
                        @php($left = $inquiry->status->value === 'open' ? (int) max(0, now()->diffInMinutes($inquiry->created_at->addHours($slaHours), false)) : null)
                        <a href="{{ route('rate-inquiries.show', $inquiry) }}" class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-amber-50 px-4 py-2 text-sm text-amber-900">
                            <span>Rate inquiry {{ $inquiry->routeLabel() }} · {{ $inquiry->status->value === 'open' ? 'menunggu harga' : 'sudah dijawab' }}</span>
                            @if ($left !== null)<span class="font-mono text-xs">{{ $left > 0 ? 'sisa '.intdiv($left, 60).' j '.($left % 60).' m' : 'lewat SLA' }}</span>@endif
                        </a>
                    @endif

                    <ol class="flex max-h-[28rem] flex-col gap-2 overflow-y-auto bg-canvas p-4" aria-label="Riwayat pesan">
                        @foreach ($thread as $m)
                            <li @class(['max-w-[85%] rounded-2xl px-3 py-2 text-sm', 'self-start bg-white' => $m->direction === 'in', 'self-end bg-brand-100' => $m->direction === 'out'])>
                                <p class="whitespace-pre-line">{{ $m->body }}</p>
                                <p class="mt-1 text-[11px] text-muted">{{ $m->direction === 'out' ? ($m->sender?->name ?? 'Anda').' · ' : '' }}{{ $m->received_at->translatedFormat('j M H.i') }}</p>
                            </li>
                        @endforeach
                    </ol>

                    @if ($canHandle)
                        <div class="border-t border-line p-4">
                            @if ($windowOpen)
                                <form method="POST" action="{{ route('wa-inbox.reply', $selected) }}" class="flex flex-col gap-2" data-confirm-title="Kirim balasan?" data-confirm-message="Pesan dikirim ke +{{ $selected->from_e164 }} lewat WhatsApp." data-confirm-ok="Kirim" data-loading-text="Mengirim…">
                                    @csrf
                                    <x-textarea name="body" label="Balas" rows="3" required />
                                    <div><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Kirim balasan</button></div>
                                </form>
                            @else
                                <p class="text-sm text-muted">Jendela balasan 24 jam sudah lewat atau nomor tidak bisa dikirimi. WhatsApp hanya mengizinkan template untuk memulai percakapan lagi, gunakan campaign.</p>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </section>
    </div>
</div>
@endsection
