@extends('layouts.app')

@section('title', 'Inbox Lead')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Inbox Lead</h1>
            <p class="text-muted">Lead yang belum punya sales pemilik di {{ $activeCompany->name }}. Batas penugasan {{ $slaHours }} jam.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('pipeline.create')<a href="{{ route('opportunities.create') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">+ Lead manual</a>@endcan
            @if ($canAssign && $leads->isNotEmpty())
                <form method="POST" action="{{ route('leads.assign-all') }}">@csrf
                    <button type="submit" class="min-h-11 rounded-lg border border-brand-600 bg-white px-4 text-sm font-semibold text-brand-700 hover:bg-brand-50">Tugaskan semua sesuai saran</button>
                </form>
            @endif
        </div>
    </header>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3" aria-label="Ringkasan">
        <div class="rounded-xl border border-line bg-white p-4"><div class="text-sm text-muted">Belum ditugaskan</div><div class="font-mono text-2xl font-semibold">{{ $leads->count() }}</div></div>
        <div class="rounded-xl border border-line bg-white p-4"><div class="text-sm text-muted">Lewat batas {{ $slaHours }} jam</div><div class="font-mono text-2xl font-semibold {{ $lateCount ? 'text-red-600' : '' }}">{{ $lateCount }}</div></div>
        <div class="rounded-xl border border-line bg-white p-4"><div class="text-sm text-muted">Sales tersedia</div><div class="font-mono text-2xl font-semibold">{{ $candidates->count() }}</div></div>
    </section>

    <div class="grid gap-5 lg:grid-cols-3">
        <section class="rounded-xl border border-line bg-white p-5 lg:col-span-2">
            <h2 class="mb-2 font-semibold">Menunggu penugasan</h2>
            <ul class="flex flex-col divide-y divide-line">
                @forelse ($leads as $lead)
                    @php($late = $lead->created_at->lt(now()->subHours($slaHours)))
                    @php($suggested = $suggestions[$lead->id] ?? null)
                    <li class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('customers.show', $lead->customer) }}" class="font-semibold text-brand-700 hover:underline">{{ $lead->customer->name }}</a>
                                @if ($lead->source)<span class="rounded bg-brand-50 px-1.5 py-0.5 text-xs font-semibold text-brand-700">{{ $lead->source->name }}</span>@endif
                            </div>
                            <div class="text-muted">{{ $lead->title }}</div>
                            @if ($suggested)<div class="text-xs text-muted">Saran sistem: <span class="font-medium text-ink">{{ $suggested->name }}</span> ({{ $suggestionNotes[$lead->id] ?? '' }})</div>@endif
                            <div class="text-xs {{ $late ? 'text-red-600' : 'text-muted' }}">{{ $lead->branch?->name ?? 'Tanpa cabang' }} · masuk {{ $lead->created_at->diffForHumans() }}@if ($late) · lewat batas @endif</div>
                        </div>
                        @if ($canAssign)
                            <form method="POST" action="{{ route('leads.assign', $lead) }}" class="flex items-end gap-2">
                                @csrf
                                <div class="flex flex-col gap-1">
                                    <label for="owner-{{ $lead->id }}" class="text-xs text-muted">Ditugaskan ke</label>
                                    <select id="owner-{{ $lead->id }}" name="owner_id" class="h-11 min-w-44 rounded-lg border border-line bg-white px-3 text-sm">
                                        @foreach ($candidates as $candidate)
                                            <option value="{{ $candidate->id }}" @selected($suggested?->is($candidate))>{{ $candidate->name }} ({{ $workload[$candidate->id] ?? 0 }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700" @disabled($candidates->isEmpty())>Tugaskan</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="py-10 text-center text-muted">Tidak ada lead yang menunggu. Semua sudah punya sales.</li>
                @endforelse
            </ul>
        </section>

        <aside class="flex flex-col gap-5">
        <section class="rounded-xl border border-line bg-white p-5" aria-label="Aturan pembagian">
            <h2 class="mb-2 font-semibold">Aturan pembagian</h2>
            <ol class="flex list-decimal flex-col gap-2 pl-5 text-sm">
                <li><span class="font-medium">Cabang sama dulu.</span> <span class="text-muted">Sales yang ditempatkan di cabang lead diutamakan.</span></li>
                <li><span class="font-medium">Beban teringan.</span> <span class="text-muted">Dipilih yang opportunity terbukanya paling sedikit; penugasan massal dibagi bertahap.</span></li>
                <li><span class="font-medium">Cadangan.</span> <span class="text-muted">Bila cabang tidak punya sales, kandidatnya seluruh sales perusahaan.</span></li>
            </ol>
            <h3 class="mb-1 mt-4 text-sm font-semibold">Menunggu per sumber</h3>
            <ul class="flex flex-col gap-1 text-sm">
                @forelse ($bySource as $name => $n)<li class="flex justify-between"><span>{{ $name }}</span><span class="font-mono">{{ $n }}</span></li>@empty<li class="text-muted">Tidak ada lead menunggu.</li>@endforelse
            </ul>
            <h3 class="mb-1 mt-4 text-sm font-semibold">Batas penugasan {{ $slaHours }} jam</h3>
            <p class="text-sm text-muted">Lead yang belum ditugaskan melewati batas dikirim ke Supervisor cabang sebagai notifikasi.</p>
        </section>
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Beban sales</h2>
            <ul class="flex flex-col gap-3 text-sm">
                @forelse ($candidates as $candidate)
                    <li>
                        <div class="flex justify-between"><span class="font-medium">{{ $candidate->name }}</span><span class="font-mono">{{ $workload[$candidate->id] ?? 0 }}</span></div>
                        <div class="mt-1 h-2 rounded bg-canvas"><div class="h-2 rounded bg-brand-500" style="width: {{ min(100, (($workload[$candidate->id] ?? 0) / 20) * 100) }}%"></div></div>
                    </li>
                @empty
                    <li class="text-muted">Belum ada sales aktif di perusahaan ini.</li>
                @endforelse
            </ul>
            <p class="mt-3 text-xs text-muted">Jumlah opportunity aktif per sales, dipakai untuk saran penugasan.</p>
        </section>
        </aside>
    </div>
</div>
@endsection
