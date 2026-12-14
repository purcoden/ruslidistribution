@extends('layouts.app')

@section('title', 'Leads & Pipeline')

@section('content')
@php($money = fn (int $v) => 'Rp '.number_format($v / 1_000_000, 0, ',', '.').' jt')
<div class="flex flex-col gap-5"
     x-data="kanban({ url: '{{ url('/opportunities') }}', token: '{{ csrf_token() }}', canMove: {{ $canMove ? 'true' : 'false' }} })">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Leads &amp; Pipeline</h1>
            <p class="text-muted">{{ $total }} opportunity ditampilkan · seret kartu untuk pindah tahap
                @if ($unassignedCount > 0)· <a href="{{ route('leads.inbox') }}" class="font-medium text-brand-700 underline">{{ $unassignedCount }} lead menunggu penugasan</a>@endif
            </p>
        </div>
        <div class="flex gap-2">
            @can('lead_inbox.view')<a href="{{ route('leads.inbox') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Distribusi lead</a>@endcan
            @if ($canCreate)<a href="{{ route('opportunities.create') }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Opportunity baru</a>@endif
        </div>
    </header>

    @php($view = $filters['view'] ?? 'kanban')
    <form method="GET" class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4">
        <input type="hidden" name="view" value="{{ $view }}">
        <x-field name="q" label="Cari" :value="$filters['q'] ?? null" placeholder="Nama perusahaan atau PIC" class="min-w-56 flex-1" />
        <x-select name="branch_id" label="Cabang" :options="$branches->pluck('name', 'id')->all()" :value="$filters['branch_id'] ?? null" placeholder="Semua cabang" />
        <x-select name="owner_id" label="Sales" :options="$owners->pluck('name', 'id')->all()" :value="$filters['owner_id'] ?? null" placeholder="Semua sales" />
        <x-select name="service" label="Layanan" :options="$services" :value="$filters['service'] ?? null" placeholder="Semua layanan" />
        <x-select name="tier" label="Tier" :options="['A' => 'A', 'B' => 'B', 'C' => 'C']" :value="$filters['tier'] ?? null" placeholder="Semua tier" />
        <button type="submit" class="min-h-11 rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white">Terapkan</button>
        <a href="{{ route('pipeline.index') }}" class="flex min-h-11 items-center px-1 text-sm text-muted underline">Reset</a>
        <div class="ml-auto flex rounded-lg border border-line p-0.5 text-sm" role="group" aria-label="Tampilan">
            @foreach (['kanban' => 'Kanban', 'table' => 'Tabel'] as $key => $label)
                <a href="{{ route('pipeline.index', array_merge(request()->except('view'), ['view' => $key])) }}" @class(['flex min-h-10 items-center rounded-md px-3', 'bg-brand-50 font-semibold text-brand-700' => $view === $key])>{{ $label }}</a>
            @endforeach
        </div>
    </form>

    <p x-show="error" x-cloak x-text="error" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"></p>

    @if ($view === 'table')
        <section class="hidden overflow-hidden rounded-xl border border-line bg-white lg:block">
            <div class="overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm">
                <thead class="border-b border-line text-xs text-muted"><tr><th class="w-12 p-3">No.</th><th class="p-3">Customer</th><th class="p-3">Opportunity</th><th class="p-3">Tahap</th><th class="p-3">Sales</th><th class="p-3 text-right">Nilai</th><th class="p-3">Tanggal</th></tr></thead>
                <tbody>
                    @forelse ($columns->flatMap(fn ($c) => $c['items']) as $o)
                        <tr class="border-b border-line">
                            <td class="p-3 tabular-nums text-muted">{{ $loop->iteration }}</td>
                            <td class="p-3 font-semibold"><a href="{{ route('opportunities.show', $o) }}" class="hover:underline">{{ $o->customer->name }}</a> @if ($o->customer->tier)<span class="ml-1 rounded border border-line px-1.5 text-xs">{{ $o->customer->tier->value }}</span>@endif</td>
                            <td class="p-3 text-muted">{{ $o->title }}</td>
                            <td class="p-3"><x-stage-chip :stage="$o->stage" /></td>
                            <td class="p-3">{{ $o->owner?->name }}</td>
                            <td class="p-3 text-right font-mono">{{ $o->est_value_idr > 0 ? $money($o->est_value_idr) : '—' }}</td>
                            <td class="p-3 text-muted">{{ ($o->next_visit_at ?? $o->created_at)->translatedFormat('j M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-10 text-center text-muted">Tidak ada opportunity.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    @else
    {{-- Tampilan ponsel: chip tahap + daftar kartu dengan aksi cepat (tanpa seret) --}}
    <div class="lg:hidden" x-data="{ stage: '{{ $columns->first(fn ($c) => $c['items']->isNotEmpty())['stage']->value ?? 'new' }}' }" aria-label="Pipeline saya">
        <div class="-mx-4 overflow-x-auto px-4 pb-2"><div class="flex min-w-max gap-2" role="tablist" aria-label="Tahap">
            @foreach ($columns as $column)
                <button type="button" role="tab" @click="stage = '{{ $column['stage']->value }}'" :aria-selected="stage === '{{ $column['stage']->value }}'"
                        :class="stage === '{{ $column['stage']->value }}' ? 'border-brand-900 bg-brand-900 text-white' : 'border-line bg-white'"
                        class="flex min-h-11 items-center rounded-full border px-4 text-sm font-medium">{{ $column['stage']->label() }} · {{ $column['items']->count() }}</button>
            @endforeach
        </div></div>
        @foreach ($columns as $column)
            @php($st = $column['stage'])
            <section x-show="stage === '{{ $st->value }}'" x-cloak class="mt-2 flex flex-col gap-3">
                <div class="flex items-baseline justify-between"><h2 class="font-semibold">{{ $st->label() }}</h2><span class="font-mono text-sm text-muted">{{ $column['items']->sum('est_value_idr') > 0 ? $money((int) $column['items']->sum('est_value_idr')) : 'Nilai belum diisi' }}</span></div>
                @forelse ($column['items'] as $o)
                    @php($contact = $o->customer->primaryContact)
                    <article class="rounded-xl border border-line bg-white p-4 shadow-sm">
                        <div class="flex items-start justify-between gap-2">
                            <a href="{{ route('opportunities.show', $o) }}" class="font-semibold leading-snug">{{ $o->customer->name }}</a>
                            @if ($o->customer->tier)<span class="shrink-0 rounded border border-line px-1.5 text-xs font-semibold">Tier {{ $o->customer->tier->value }}</span>@endif
                        </div>
                        <p class="mt-0.5 text-sm text-muted">{{ $o->title }}</p>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]">
                            @if ($o->source)<span class="rounded border border-line px-1.5 text-muted">Sumber: {{ $o->source->name }}</span>@endif
                            @if ($pendingQuotes->has($o->id))<span class="rounded bg-amber-100 px-1.5 font-semibold text-amber-900">Menunggu approval</span>@endif
                            @if ($lateTasks->has($o->id))<span class="rounded bg-amber-100 px-1.5 font-semibold text-amber-900">Follow-up terlambat</span>@endif
                        </div>
                        <div class="mt-2 flex items-center justify-between text-sm"><span class="font-mono font-medium">{{ $o->est_value_idr > 0 ? $money($o->est_value_idr) : 'Belum dinilai' }}</span><span class="text-xs text-muted">{{ ($o->next_visit_at ?? $o->created_at)->translatedFormat('j M') }}</span></div>
                        <div class="mt-3 grid grid-cols-3 gap-2 border-t border-line pt-3 text-sm">
                            @if ($contact?->whatsapp_e164)<a href="https://wa.me/{{ $contact->whatsapp_e164 }}" target="_blank" rel="noopener noreferrer" class="flex min-h-11 items-center justify-center rounded-lg border border-line font-medium">WhatsApp</a>@else<span class="flex min-h-11 items-center justify-center rounded-lg border border-line text-muted/60">WhatsApp</span>@endif
                            @if ($contact?->phone_e164)<a href="tel:+{{ $contact->phone_e164 }}" class="flex min-h-11 items-center justify-center rounded-lg border border-line font-medium">Telepon</a>@else<span class="flex min-h-11 items-center justify-center rounded-lg border border-line text-muted/60">Telepon</span>@endif
                            @if ($canMove)
                                <label class="relative flex min-h-11 items-center justify-center rounded-lg bg-brand-600 font-semibold text-white">Pindah tahap
                                    <select aria-label="Pindah tahap {{ $o->customer->name }}" class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                                            @change="if ($event.target.value) { mobileMove({{ $o->id }}, $event.target.value); $event.target.value = '' }">
                                        <option value="">Pilih tahap</option>
                                        @foreach ($columns as $target)@if ($target['stage'] !== $st)<option value="{{ $target['stage']->value }}">{{ $target['stage']->label() }}</option>@endif @endforeach
                                    </select>
                                </label>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="rounded-xl border border-dashed border-line p-8 text-center text-sm text-muted">Belum ada opportunity di tahap ini.</p>
                @endforelse
            </section>
        @endforeach
    </div>

    <div class="hidden lg:block">
    <div class="overflow-x-auto pb-3">
        <div class="flex min-w-max gap-3">
            @foreach ($columns as $column)
                @php($stage = $column['stage'])
                <section class="flex w-72 shrink-0 flex-col gap-2 rounded-xl bg-[#ebeef2] p-2.5" aria-label="{{ $stage->label() }}">
                    <header class="px-1.5 pt-1">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-sm font-semibold">{{ $stage->label() }}</h2>
                            <span class="rounded-full bg-white px-2 text-xs font-semibold" data-count>{{ $column['items']->count() }}</span>
                        </div>
                        <div class="font-mono text-xs text-muted">{{ $column['items']->sum('est_value_idr') > 0 ? $money((int) $column['items']->sum('est_value_idr')) : 'Nilai belum diisi' }}@if ($stage->isClosed()) · 30 hari terakhir @endif</div>
                        @php($hint = ['visit_scheduled' => 'Wajib ada jadwal kunjungan', 'quotation_sent' => 'Otomatis saat quotation dikirim', 'won' => 'Wajib nilai deal', 'lost' => 'Wajib alasan kalah'][$stage->value] ?? null)
                        @if ($hint)<div class="mt-0.5 text-[11px] text-muted">{{ $hint }}</div>@endif
                    </header>
                    <div class="flex min-h-24 flex-col gap-2" data-stage="{{ $stage->value }}" x-ref="col_{{ $stage->value }}">
                        @foreach ($column['items'] as $opportunity)
                            <article class="cursor-grab rounded-lg border border-line bg-white p-3 shadow-sm active:cursor-grabbing" data-id="{{ $opportunity->id }}">
                                <div class="flex items-start justify-between gap-2">
                                    <a href="{{ route('opportunities.show', $opportunity) }}" draggable="false" class="text-sm font-semibold leading-snug hover:underline">{{ $opportunity->customer->name }}</a>
                                    @if ($opportunity->customer->tier)<span class="shrink-0 rounded border border-line px-1.5 text-xs font-semibold">{{ $opportunity->customer->tier->value }}</span>@endif
                                </div>
                                <div class="mt-0.5 text-xs text-muted">{{ $opportunity->title }}</div>
                                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                    @if ($opportunity->source)<span class="rounded border border-line px-1.5 text-[11px] text-muted">Sumber: {{ $opportunity->source->name }}</span>@endif
                                    @if ($opportunity->engagement->value === 'responded')<span class="rounded bg-brand-50 px-1.5 text-[11px] font-semibold text-brand-700">Responded</span>@endif
                                    @if ($pendingQuotes->has($opportunity->id))<span class="rounded bg-amber-100 px-1.5 text-[11px] font-semibold text-amber-900">Menunggu approval</span>@endif
                                    @if ($lateTasks->has($opportunity->id))<span class="rounded bg-amber-100 px-1.5 text-[11px] font-semibold text-amber-900">Follow-up terlambat</span>@endif
                                    @if ($approvedVisits->has($opportunity->id) && ! $pendingQuotes->has($opportunity->id))<span class="rounded bg-brand-50 px-1.5 text-[11px] font-semibold text-brand-700">Kunjungan disetujui</span>@endif
                                </div>
                                <div class="mt-2 flex items-center justify-between border-t border-line/70 pt-2 text-xs">
                                    <span class="font-mono font-medium">{{ $opportunity->est_value_idr > 0 ? $money($opportunity->est_value_idr) : 'Belum dinilai' }}</span>
                                    <span class="flex items-center gap-1.5 text-muted"><span>{{ ($opportunity->next_visit_at ?? $opportunity->created_at)->translatedFormat('j M') }}</span>
                                        <span class="flex size-5 items-center justify-center rounded-full bg-brand-100 text-[9px] font-bold text-brand-700" title="{{ $opportunity->owner?->name }}">{{ collect(preg_split('/\s+/', (string) $opportunity->owner?->name))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') }}</span></span>
                                </div>
                            </article>
                        @endforeach
                    </div>
                    @if ($canCreate && ! $stage->isClosed())<a href="{{ route('opportunities.create') }}" class="flex min-h-10 items-center justify-center rounded-lg border border-dashed border-[#98A2B3] text-xs font-medium text-muted hover:bg-white">+ Tambah</a>@endif
                </section>
            @endforeach
        </div>
    </div>
    </div>

    @endif

    <p class="text-xs text-muted">Aturan pindah tahap divalidasi server: Field Visit Scheduled wajib punya jadwal kunjungan · Closed Lost wajib isi alasan · Badge engagement terpisah dari tahap pipeline.</p>

    {{-- Dialog untuk tahap yang butuh isian tambahan --}}
    <div x-show="pending" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-4 sm:items-center" @keydown.escape.window="cancel()">
        <form @submit.prevent="confirm()" class="flex w-full max-w-md flex-col gap-4 rounded-2xl bg-white p-5 shadow-xl" role="dialog" aria-modal="true" aria-labelledby="stage-dialog-title">
            <h2 id="stage-dialog-title" class="text-lg font-semibold" x-text="pending ? 'Pindah ke ' + pending.label : ''"></h2>
            <div x-show="pending && pending.stage === 'lost'" class="flex flex-col gap-1.5">
                <label for="dlg-reason" class="text-sm font-medium">Alasan kalah</label>
                <select id="dlg-reason" x-model="form.lost_reason_id" class="h-11 rounded-lg border border-line px-3">
                    <option value="">Pilih alasan</option>
                    @foreach ($lostReasons as $reason)<option value="{{ $reason->id }}">{{ $reason->name }}</option>@endforeach
                </select>
            </div>
            <div x-show="pending && pending.stage === 'visit_scheduled'" class="flex flex-col gap-1.5">
                <label for="dlg-visit" class="text-sm font-medium">Tanggal dan jam kunjungan</label>
                <input id="dlg-visit" type="datetime-local" x-model="form.next_visit_at" class="h-11 rounded-lg border border-line px-3">
            </div>
            <div x-show="pending && pending.stage === 'won'" class="flex flex-col gap-1.5">
                <label for="dlg-value" class="text-sm font-medium">Nilai deal (Rp)</label>
                <input id="dlg-value" type="text" x-money inputmode="numeric" x-model="form.est_value_idr" class="h-11 rounded-lg border border-line px-3">
            </div>
            <p x-show="dialogError" x-text="dialogError" role="alert" class="text-sm text-red-600"></p>
            <div class="flex justify-end gap-2">
                <button type="button" @click="cancel()" class="min-h-11 rounded-lg border border-line px-4 font-medium">Batal</button>
                <button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white">Pindahkan</button>
            </div>
        </form>
    </div>
</div>
@endsection
