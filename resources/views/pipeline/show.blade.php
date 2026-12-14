@extends('layouts.app')

@section('title', $opportunity->title)

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header>
        <a href="{{ route('pipeline.index') }}" class="text-sm text-muted underline">← Pipeline</a>
        <div class="mt-1 flex flex-wrap items-center gap-3">
            <h1 class="text-2xl font-bold tracking-tight">{{ $opportunity->title }}</h1>
            <x-stage-chip :stage="$opportunity->stage" class="text-sm" />
        </div>
        <p class="text-muted"><a class="font-medium text-brand-700 hover:underline" href="{{ route('customers.show', $opportunity->customer) }}">{{ $opportunity->customer->name }}</a>
            · {{ $opportunity->owner?->name ?? 'Belum ditugaskan' }}@if ($opportunity->branch) · {{ $opportunity->branch->name }}@endif @if ($opportunity->source) · Sumber: {{ $opportunity->source->name }}@endif</p>
    </header>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="flex flex-col gap-5 lg:col-span-2">
            @if ($canUpdate)
                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="mb-3 font-semibold">Pindah tahap</h2>
                    @if ($opportunity->owner_id === null)
                        <p class="mb-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Lead ini belum punya sales pemilik. Tugaskan dulu lewat <a class="font-medium underline" href="{{ route('leads.inbox') }}">Inbox Lead</a>.</p>
                    @endif
                    <form method="POST" action="{{ route('opportunities.transition', $opportunity) }}" class="grid gap-3 sm:grid-cols-2">
                        @csrf
                        <x-select name="stage" label="Tahap" required :options="collect($stages)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$opportunity->stage->value" />
                        <x-field name="est_value_idr" label="Nilai deal (Rp)" x-money inputmode="numeric" :value="$opportunity->est_value_idr ?: null" hint="Wajib untuk Closed Won." />
                        <x-field name="next_visit_at" label="Tanggal kunjungan" type="datetime-local" :value="$opportunity->next_visit_at?->format('Y-m-d\TH:i')" hint="Wajib untuk Field Visit Scheduled." />
                        <x-select name="lost_reason_id" label="Alasan kalah" placeholder="—" :options="$lostReasons->pluck('name', 'id')->all()" hint="Wajib untuk Closed Lost." />
                        <x-field name="note" label="Catatan" class="sm:col-span-2" />
                        <div class="sm:col-span-2"><button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Pindahkan</button></div>
                    </form>
                </section>

                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="mb-3 font-semibold">Detail</h2>
                    <form method="POST" action="{{ route('opportunities.update', $opportunity) }}" class="grid gap-3 sm:grid-cols-2">
                        @csrf @method('PATCH')
                        <x-field name="title" label="Judul" required class="sm:col-span-2" :value="$opportunity->title" />
                        <fieldset class="sm:col-span-2">
                            <legend class="mb-1 text-sm font-medium">Layanan</legend>
                            <div class="flex flex-wrap gap-x-5">
                                @foreach ($services as $value => $label)
                                    <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="service_types[]" value="{{ $value }}" @checked(in_array($value, old('service_types', $opportunity->service_types ?? []), true)) class="size-5 rounded border-line text-brand-600">{{ $label }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                        <x-field name="est_value_idr" label="Perkiraan nilai (Rp)" x-money inputmode="numeric" :value="$opportunity->est_value_idr" />
                        <x-select name="source_id" label="Sumber lead" placeholder="Tidak diketahui" :options="$sources->pluck('name', 'id')->all()" :value="$opportunity->source_id" />
                        <div class="sm:col-span-2"><button type="submit" class="min-h-11 rounded-lg bg-brand-900 px-5 font-semibold text-white">Simpan</button></div>
                    </form>
                </section>
            @else
                <section class="rounded-xl border border-line bg-white p-5 text-sm">
                    <h2 class="mb-2 font-semibold">Detail</h2>
                    <p>Nilai: Rp {{ number_format($opportunity->est_value_idr, 0, ',', '.') }}</p>
                    <p class="text-muted">Anda hanya bisa melihat opportunity ini.</p>
                </section>
            @endif

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Riwayat tahap</h2>
                <ol class="flex flex-col gap-3 text-sm">
                    @foreach ($opportunity->history as $entry)
                        <li class="flex gap-3">
                            <span class="mt-1.5 size-2.5 shrink-0 rounded-full bg-brand-600" aria-hidden="true"></span>
                            <div>
                                <div class="font-medium">{{ $entry->from_stage ? $entry->from_stage->label().' → ' : '' }}{{ $entry->to_stage->label() }}</div>
                                <div class="text-xs text-muted">{{ $entry->created_at->translatedFormat('j M Y H.i') }}@if ($entry->user) · {{ $entry->user->name }}@endif @if ($entry->note) · {{ $entry->note }}@endif</div>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="flex flex-col gap-5">
            <section class="rounded-xl border border-line bg-white p-5 text-sm">
                <h2 class="mb-2 font-semibold">Ringkasan</h2>
                <dl class="grid grid-cols-2 gap-2">
                    <dt class="text-muted">Nilai</dt><dd class="text-right font-mono">Rp {{ number_format($opportunity->est_value_idr, 0, ',', '.') }}</dd>
                    <dt class="text-muted">Layanan</dt><dd class="text-right">{{ collect($opportunity->service_types ?? [])->map(fn ($s) => $services[$s] ?? $s)->join(', ') ?: '—' }}</dd>
                    <dt class="text-muted">Kunjungan</dt><dd class="text-right">{{ $opportunity->next_visit_at?->translatedFormat('j M Y H.i') ?? '—' }}</dd>
                    @if ($opportunity->lostReason)<dt class="text-muted">Alasan kalah</dt><dd class="text-right">{{ $opportunity->lostReason->name }}</dd>@endif
                </dl>
            </section>

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Task</h2>
                <ul class="mb-3 flex flex-col gap-2 text-sm">
                    @forelse ($opportunity->tasks as $task)
                        <li class="{{ $task->isDone() ? 'text-muted line-through' : '' }}">{{ $task->title }}<div class="text-xs {{ $task->isLate() ? 'text-red-600' : 'text-muted' }}">{{ $task->due_at->translatedFormat('j M Y H.i') }}</div></li>
                    @empty
                        <li class="text-muted">Belum ada task.</li>
                    @endforelse
                </ul>
                @can('tasks.create')
                    <details class="rounded-lg border border-dashed border-line p-3">
                        <summary class="min-h-11 cursor-pointer py-2 text-sm font-medium text-brand-700">+ Tambah task</summary>
                        <form method="POST" action="{{ route('tasks.store') }}" class="mt-3 grid gap-3">
                            @csrf
                            <input type="hidden" name="opportunity_id" value="{{ $opportunity->id }}">
                            <x-field name="title" label="Judul" required />
                            <x-select name="type" label="Jenis" required :options="collect(\App\Support\Enums\TaskType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" />
                            <x-field name="due_date" label="Tanggal" type="date" required :value="now()->addDay()->format('Y-m-d')" />
                            <x-field name="due_time" label="Jam" type="time" value="09:00" />
                            <button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white">Tambah</button>
                        </form>
                    </details>
                @endcan
            </section>

            <section class="rounded-xl border border-line bg-white p-5 text-sm">
                <h2 class="mb-3 font-semibold">Interaksi terbaru</h2>
                <ul class="flex flex-col gap-2">
                    @forelse ($opportunity->interactions as $interaction)
                        <li><span class="font-medium">{{ $interaction->kind->label() }}</span> · {{ $interaction->summary }}<div class="text-xs text-muted">{{ $interaction->occurred_at->translatedFormat('j M Y H.i') }}</div></li>
                    @empty
                        <li class="text-muted">Belum ada interaksi. Catat dari halaman customer.</li>
                    @endforelse
                </ul>
            </section>
        </aside>
    </div>
</div>
@endsection
