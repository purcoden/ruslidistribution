@extends('layouts.app')

@section('title', 'Follow-up & Task')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Follow-up &amp; Task</h1>
            <p class="text-muted">{{ now()->translatedFormat('l, j F Y') }} · {{ $counts['today'] }} task hari ini @if ($counts['late'] > 0), <span class="font-medium text-red-700">{{ $counts['late'] }} terlambat</span>@endif</p>
        </div>
        @if ($canSeeAll)
            <div class="flex rounded-lg border border-line bg-white p-0.5 text-sm" role="group" aria-label="Cakupan">
                <a href="{{ route('tasks.index', ['tab' => $tab, 'scope' => 'mine']) }}" class="flex min-h-10 items-center rounded-md px-3 {{ $scope === 'mine' ? 'bg-brand-50 font-semibold text-brand-700' : '' }}">Milik saya</a>
                <a href="{{ route('tasks.index', ['tab' => $tab, 'scope' => 'all']) }}" class="flex min-h-10 items-center rounded-md px-3 {{ $scope === 'all' ? 'bg-brand-50 font-semibold text-brand-700' : '' }}">Semua</a>
            </div>
        @endif
    </header>

    <nav class="flex flex-wrap gap-2" aria-label="Kelompok task">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('tasks.index', array_filter(['tab' => $key, 'scope' => $scope, 'sales' => $filters['sales'], 'type' => $filters['type']])) }}"
               @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $tab === $key, 'border-line bg-white' => $tab !== $key])
               @if ($tab === $key) aria-current="page" @endif>{{ $label }} · {{ $counts[$key] }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('tasks.index') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4" aria-label="Filter task">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="scope" value="{{ $scope }}">
        @if ($canSeeAll && $scope === 'all')
            <x-select name="sales" label="Sales" placeholder="Semua sales" :options="$assignees->pluck('name', 'id')->all()" :value="$filters['sales']" />
        @endif
        <x-select name="type" label="Jenis" placeholder="Semua jenis" :options="collect($types)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" :value="$filters['type']" />
        <button class="min-h-11 rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white hover:bg-brand-950">Terapkan</button>
        @if ($filters['sales'] || $filters['type'])<a href="{{ route('tasks.index', ['tab' => $tab, 'scope' => $scope]) }}" class="flex min-h-11 items-center px-2 text-sm text-muted underline">Reset</a>@endif
    </form>

    <div class="grid gap-5 lg:grid-cols-5">
    <section class="rounded-xl border border-line bg-white lg:col-span-3">
        <ul class="divide-y divide-line">
            @forelse ($tasks as $task)
                <li class="flex items-start gap-3 p-4">
                    @can('update', $task)
                        <form method="POST" action="{{ route('tasks.toggle', $task) }}">
                            @csrf @method('PATCH')
                            <button type="submit" class="flex size-11 items-center justify-center rounded-lg hover:bg-canvas" aria-label="{{ $task->isDone() ? 'Buka kembali' : 'Tandai selesai' }}: {{ $task->title }}">
                                <span @class(['flex size-6 items-center justify-center rounded border-2', 'border-brand-600 bg-brand-600 text-white' => $task->isDone(), 'border-line' => ! $task->isDone()])>
                                    @if ($task->isDone())<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>@endif
                                </span>
                            </button>
                        </form>
                    @endcan
                    <div class="min-w-0 flex-1 text-sm">
                        <a href="{{ route('tasks.index', array_filter(['tab' => $tab, 'scope' => $scope, 'sales' => $filters['sales'], 'type' => $filters['type'], 't' => $task->id])) }}" class="block font-semibold hover:underline {{ $task->isDone() ? 'text-muted line-through' : '' }} {{ $selected?->id === $task->id ? 'text-brand-700' : '' }}">{{ $task->title }}</a>
                        <div class="text-muted">
                            @if ($task->customer)<a class="hover:underline" href="{{ route('customers.show', $task->customer) }}">{{ $task->customer->name }}</a> · @endif{{ $task->assignee?->name }}
                        </div>
                        @if (! $task->isDone() && $task->customer)
                            @php($contact = $task->customer->primaryContact)
                            <div class="mt-2 flex flex-wrap gap-2 sm:hidden">
                                @if ($contact?->phone_e164)<a href="tel:+{{ $contact->phone_e164 }}" class="flex min-h-11 items-center rounded-lg border border-line px-4 text-sm font-medium">Telepon</a>@endif
                                @if ($contact?->whatsapp_e164)<a href="https://wa.me/{{ $contact->whatsapp_e164 }}" target="_blank" rel="noopener noreferrer" class="flex min-h-11 items-center rounded-lg border border-line px-4 text-sm font-medium">WhatsApp</a>@endif
                                <a href="{{ route('customers.show', $task->customer) }}" class="flex min-h-11 items-center rounded-lg border border-line px-4 text-sm font-medium">Customer</a>
                            </div>
                        @endif
                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <span class="rounded bg-canvas px-2 py-0.5 text-xs font-semibold">{{ $task->type->label() }}</span>
                            <span @class(['rounded px-2 py-0.5 text-xs font-semibold', 'bg-red-100 text-red-800' => $task->priority->value === 'high', 'bg-amber-100 text-amber-800' => $task->priority->value === 'medium', 'bg-canvas text-muted' => $task->priority->value === 'low'])>{{ $task->priority->label() }}</span>
                            @if (str_starts_with((string) $task->origin, 'rule:'))<span class="text-xs text-muted">Otomatis</span>@endif
                        </div>
                    </div>
                    <div class="shrink-0 text-right font-mono text-xs {{ $task->isLate() ? 'text-red-600' : 'text-muted' }}">{{ $task->isDone() ? $task->done_at->translatedFormat('j M H.i') : $task->due_at->translatedFormat('j M H.i') }}</div>
                </li>
            @empty
                <li class="p-10 text-center text-sm text-muted">Tidak ada task di kelompok ini.</li>
            @endforelse
        </ul>
    </section>

    <aside class="lg:col-span-2" aria-label="Detail task">
        @if (! $selected)
            <section class="rounded-xl border border-line bg-white p-6 text-sm text-muted">Pilih task untuk melihat riwayat interaksi customer dan mencatat interaksi baru.</section>
        @else
            <section class="flex flex-col gap-4 rounded-xl border border-line bg-white p-5">
                <div>
                    <div class="text-xs text-muted">{{ $selected->type->label() }} · {{ str_starts_with((string) $selected->origin, 'rule:') ? 'Otomatis' : 'Manual' }}</div>
                    <h2 class="font-semibold">{{ $selected->title }}</h2>
                    <p class="text-sm text-muted">@if ($selected->customer)<a class="hover:underline" href="{{ route('customers.show', $selected->customer) }}">{{ $selected->customer->name }}</a>@endif @if ($selected->opportunity) · {{ $selected->opportunity->title }}@endif</p>
                </div>

                @if ($selected->customer && $canCreate)
                    <form method="POST" action="{{ route('customers.interactions.store', $selected->customer) }}" class="grid gap-3 rounded-lg bg-canvas p-3 sm:grid-cols-2">
                        @csrf
                        @if ($selected->opportunity_id)<input type="hidden" name="opportunity_id" value="{{ $selected->opportunity_id }}">@endif
                        <div class="sm:col-span-2 text-sm font-semibold">Catat interaksi</div>
                        <x-select name="kind" label="Jenis" required :options="collect($kinds)->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all()" />
                        <x-select name="direction" label="Arah" placeholder="—" :options="['out' => 'Keluar', 'in' => 'Masuk']" />
                        <x-textarea name="summary" label="Ringkasan" rows="2" required class="sm:col-span-2" />
                        <x-field name="follow_up_on" label="Follow-up berikutnya (opsional)" type="date" :min="now()->format('Y-m-d')" class="sm:col-span-2" />
                        <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Simpan dan buat follow-up</button></div>
                    </form>
                @endif

                <div>
                    <h3 class="mb-2 text-sm font-semibold">Riwayat interaksi</h3>
                    <ol class="flex flex-col gap-3">
                        @forelse ($history as $h)
                            <li class="text-sm"><div class="font-semibold">{{ $h->kind->label() }}@if ($h->direction) <span class="font-normal text-muted">· {{ $h->direction === 'in' ? 'masuk' : 'keluar' }}</span>@endif</div><div>{{ $h->summary }}</div><div class="text-xs text-muted">{{ $h->occurred_at->translatedFormat('j M Y H.i') }}@if ($h->user) · {{ $h->user->name }}@endif</div></li>
                        @empty
                            <li class="text-sm text-muted">Belum ada interaksi tercatat.</li>
                        @endforelse
                    </ol>
                    <p class="mt-3 text-xs text-muted">Panggilan, WhatsApp, email, dan meeting tercatat di sini. Balasan WhatsApp masuk otomatis.</p>
                </div>
            </section>
        @endif
    </aside>
    </div>

    <section class="rounded-xl border border-line bg-white p-5" aria-label="Pengingat otomatis">
        <h2 class="font-semibold">Pengingat otomatis</h2>
        <p class="text-sm text-muted">Task dibuat sistem. Sales dan supervisor mendapat notifikasi sesuai aturan di Audit &amp; Notifikasi.</p>
        <ul class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
            @foreach ($automations as $a)
                <li class="rounded-lg border border-line p-3"><div class="flex items-baseline justify-between gap-2"><span class="font-medium">{{ $a['title'] }}</span><span class="shrink-0 font-mono text-xs text-muted">{{ $a['count'] }} / 30 hari</span></div><p class="mt-1 text-muted">{{ $a['detail'] }}</p></li>
            @endforeach
        </ul>
    </section>

    @if ($canCreate)
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Task baru</h2>
            <form method="POST" action="{{ route('tasks.store') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @csrf
                <x-field name="title" label="Judul" required class="sm:col-span-2 lg:col-span-4" />
                <x-select name="type" label="Jenis" required :options="collect($types)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" />
                <x-select name="priority" label="Prioritas" :options="collect($priorities)->mapWithKeys(fn ($p) => [$p->value => $p->label()])->all()" value="medium" />
                <x-field name="due_date" label="Tanggal" type="date" required :value="now()->format('Y-m-d')" />
                <x-field name="due_time" label="Jam" type="time" value="09:00" />
                @if ($assignees->isNotEmpty())
                    <x-select name="assignee_id" label="Untuk" placeholder="Saya sendiri" :options="$assignees->pluck('name', 'id')->all()" />
                @endif
                <div class="flex items-end"><button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Tambah task</button></div>
            </form>
        </section>
    @endif
</div>
@endsection
