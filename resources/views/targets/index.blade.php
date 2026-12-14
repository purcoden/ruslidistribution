@extends('layouts.app')

@section('title', 'Target & KPI')

@section('content')
@php($anyEditable = collect($editable)->contains(true))
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Target &amp; KPI</h1>
            <p class="text-muted">Pencapaian dihitung langsung dari data CRM, bukan diisi manual. Hari ke-{{ $today }} dari {{ $daysInMonth }} · laju ideal {{ $pace }}%</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
        @if ($branches->isNotEmpty())
            <form method="GET" action="{{ route('targets.index') }}"><input type="hidden" name="month" value="{{ $period->from->format('Y-m') }}">
                <select name="branch_id" aria-label="Cabang" class="h-10 rounded-lg border border-line bg-white px-2 text-sm"><option value="">Semua cabang</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchId == $b->id)>{{ $b->name }}</option>@endforeach</select>
                <button class="min-h-10 rounded-lg border border-line bg-white px-3 text-sm font-medium">Terapkan</button></form>
        @endif
        @if ($anyEditable || $canApprove)<a href="{{ route('targets.index', ['month' => $nextMonth]) }}" class="flex min-h-10 items-center rounded-lg bg-brand-600 px-3 text-sm font-semibold text-white hover:bg-brand-700">Atur target bulan depan</a>@endif
        <nav class="flex items-center gap-1 rounded-lg border border-line bg-white p-0.5 text-sm" aria-label="Periode">
            <a href="{{ route('targets.index', ['month' => $prev]) }}" class="flex min-h-10 items-center rounded-md px-3 hover:bg-canvas" aria-label="Bulan sebelumnya">‹</a>
            <span class="px-2 font-semibold">{{ $period->from->translatedFormat('F Y') }}</span>
            <a href="{{ route('targets.index', ['month' => $next]) }}" class="flex min-h-10 items-center rounded-md px-3 hover:bg-canvas" aria-label="Bulan berikutnya">›</a>
        </nav>
        </div>
    </header>

    <x-section-tabs group="analysis" active="targets.index" />

    @error('month')<p class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $message }}</p>@enderror

    @php($chip = ['draft' => ['Draft', 'bg-canvas text-muted'], 'returned' => ['Dikembalikan', 'bg-red-100 text-red-800'], 'submitted' => ['Menunggu persetujuan', 'bg-amber-100 text-amber-900'], 'approved' => ['Disetujui', 'bg-green-100 text-green-800']][$record->status])
    <section class="rounded-xl border border-line bg-white p-5" aria-label="Status target">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="font-semibold">Status target {{ $period->from->translatedFormat('F Y') }} <span class="ml-2 rounded px-2 py-0.5 text-xs font-semibold {{ $chip[1] }}">{{ $chip[0] }}</span></h2>
                @if ($record->status === 'returned' && $record->note)<p class="mt-1 text-sm text-red-800">Dikembalikan: {{ $record->note }}</p>@endif
                @if ($record->status === 'approved')<p class="mt-1 text-sm text-muted">Disetujui {{ $record->decided_at?->translatedFormat('j M Y H.i') }}. Target terkunci; perubahan hanya oleh Manager dan tercatat di audit log.</p>@endif
                @if ($record->status === 'submitted')<p class="mt-1 text-sm text-muted">Diajukan {{ $record->submitted_at?->translatedFormat('j M Y H.i') }}. Target tidak bisa diubah sampai diputuskan.</p>@endif
                @if ($hideTargets)<p class="mt-1 text-sm text-muted">Target bulan ini belum disetujui, jadi belum ditampilkan.</p>@endif
            </div>
            @if ($canSubmit)
                <form method="POST" action="{{ route('targets.submit') }}" data-confirm-title="Ajukan target?" data-confirm-message="Setelah diajukan, target tidak bisa diubah sampai diputuskan." data-confirm-ok="Ajukan">@csrf<input type="hidden" name="month" value="{{ $period->from->format('Y-m') }}"><button class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Ajukan untuk persetujuan</button></form>
            @endif
        </div>
        @if ($canSubmit || $canApprove)
            <ul class="mt-3 grid gap-2 text-sm sm:grid-cols-2" aria-label="Kelengkapan">
                @foreach ($completeness as $c)
                    <li class="flex items-center gap-2"><span @class(['flex size-5 items-center justify-center rounded-full text-xs font-bold', 'bg-green-100 text-green-800' => $c['filled'] >= $c['total'] && $c['total'] > 0, 'bg-amber-100 text-amber-900' => $c['filled'] < $c['total'] || $c['total'] === 0]) aria-hidden="true">{{ $c['filled'] >= $c['total'] && $c['total'] > 0 ? '✓' : '!' }}</span>{{ $c['label'] }}: {{ $c['filled'] }} dari {{ $c['total'] }} sales terisi</li>
                @endforeach
            </ul>
        @endif
        @if ($canApprove && $record->status === 'submitted')
            <form method="POST" action="{{ route('targets.decide') }}" class="mt-4 flex flex-wrap items-end gap-3 border-t border-line pt-4">
                @csrf
                <input type="hidden" name="month" value="{{ $period->from->format('Y-m') }}">
                <x-field name="note" label="Catatan (wajib bila mengembalikan)" class="min-w-64 flex-1" maxlength="255" />
                <button name="decision" value="return" class="min-h-11 rounded-lg border border-line bg-white px-4 font-medium">Kembalikan</button>
                <button name="decision" value="approve" class="min-h-11 rounded-lg bg-brand-600 px-4 font-semibold text-white hover:bg-brand-700">Setujui</button>
            </form>
        @endif
    </section>

    @if ($anyEditable)
        @if ($warnings)
            <section class="rounded-xl border border-amber-300 bg-amber-50 p-5" aria-label="Perlu dicek">
                <h2 class="font-semibold text-amber-900">Perlu dicek</h2>
                <p class="text-sm text-amber-900">Target berikut naik lebih dari 30% dari realisasi {{ $prevMonthLabel }}. Pastikan memang disengaja.</p>
                <ul class="mt-2 flex flex-col gap-1 text-sm">@foreach ($warnings as $w)<li><span class="font-semibold">{{ $w['who'] }}</span> · {{ $w['metric'] }}: {{ $w['text'] }}</li>@endforeach</ul>
            </section>
        @endif

        <section class="grid gap-5 lg:grid-cols-2">
            <form method="POST" action="{{ route('targets.distribute') }}" class="grid gap-3 rounded-xl border border-line bg-white p-5 sm:grid-cols-2" data-confirm-title="Bagi target?" data-confirm-message="Target jenis ini untuk semua sales yang bisa Anda atur akan diganti sesuai pembagian." data-confirm-ok="Bagi">
                @csrf
                <input type="hidden" name="month" value="{{ $period->from->format('Y-m') }}">
                <div class="sm:col-span-2"><h2 class="font-semibold">Bagi target perusahaan</h2><p class="text-sm text-muted">Isi total, sistem membaginya ke sales.</p></div>
                <x-select name="metric" label="Jenis target" required :options="collect($metrics)->mapWithKeys(fn ($m) => [$m->value => $m->label()])->all()" />
                <x-field name="total" label="Total perusahaan" required x-money inputmode="numeric" placeholder="Mis. 1.200.000.000" />
                <x-select name="mode" label="Cara membagi" required :options="['even' => 'Bagi rata', 'actual' => 'Sesuai realisasi '.$prevMonthLabel]" />
                <div class="flex items-end"><button class="min-h-11 rounded-lg border border-line bg-white px-4 font-medium">Bagi ke sales</button></div>
            </form>

            <form method="POST" action="{{ route('targets.copy') }}" class="flex flex-col gap-3 rounded-xl border border-line bg-white p-5" data-confirm-title="Salin dari {{ $prevMonthLabel }}?" data-confirm-message="Target bulan lalu disalin ke {{ $period->from->translatedFormat('F Y') }}." data-confirm-ok="Salin">
                @csrf
                <input type="hidden" name="month" value="{{ $period->from->format('Y-m') }}">
                <div><h2 class="font-semibold">Salin dari {{ $prevMonthLabel }}</h2><p class="text-sm text-muted">Pakai target bulan lalu sebagai titik awal, lalu ubah seperlunya.</p></div>
                <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="overwrite" value="1" class="size-4 rounded border-line text-brand-600"> Timpa target yang sudah terisi</label>
                <div><button class="min-h-11 rounded-lg border border-line bg-white px-4 font-medium">Salin target</button></div>
            </form>
        </section>
    @endif

    <form method="POST" action="{{ route('targets.update') }}" class="rounded-xl border border-line bg-white">
        @csrf @method('PUT')
        <input type="hidden" name="month" value="{{ $period->from->format('Y-m') }}">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="border-b border-line text-xs text-muted">
                    <tr><th class="w-12 p-3">No.</th><th class="p-3">Sales</th>@foreach ($metrics as $m)<th class="p-3">{{ $m->label() }}</th>@endforeach<th class="p-3 text-right">Rata-rata</th></tr>
                </thead>
                <tbody>
                    @forelse ($sales as $s)
                        <tr class="border-b border-line align-top">
                            <td class="p-3 tabular-nums text-muted">{{ $loop->iteration }}</td>
                            <td class="p-3 font-medium">{{ $s->name }}</td>
                            @foreach ($metrics as $m)
                                @php($t = $targets[$s->id][$m->value] ?? 0)
                                @php($a = $actual[$s->id][$m->value] ?? 0)
                                <td class="p-3">
                                    <div class="font-mono">{{ $m->format($a) }}</div>
                                    <x-progress :value="$a" :target="$t" />
                                    @if ($editable[$s->id] ?? false)
                                        <label class="mt-2 flex items-center gap-1 text-xs text-muted">Target
                                            <input name="targets[{{ $s->id }}][{{ $m->value }}]" value="{{ $t ?: '' }}" x-money inputmode="numeric" placeholder="0" class="h-9 w-28 rounded-lg border border-line px-2 text-right font-mono text-sm text-ink" aria-label="Target {{ $m->label() }} {{ $s->name }}">
                                        </label>
                                    @endif
                                </td>
                            @endforeach
                            @php($pcts = collect($metrics)->map(fn ($m) => ($targets[$s->id][$m->value] ?? 0) > 0 ? min(999, round(($actual[$s->id][$m->value] ?? 0) / $targets[$s->id][$m->value] * 100)) : null)->filter(fn ($v) => $v !== null))
                            <td class="p-3 text-right align-middle">@if ($pcts->isNotEmpty())@php($avg = (int) round($pcts->avg()))<span @class(['font-mono font-semibold', 'text-green-700' => $avg >= $pace, 'text-amber-700' => $avg < $pace])>{{ $avg }}%</span><div class="text-[11px] text-muted">{{ $avg >= $pace ? 'sesuai laju' : 'di bawah laju' }}</div>@else<span class="text-muted">—</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($metrics) + 3 }}" class="p-8 text-center text-muted">Belum ada sales di perusahaan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($anyEditable)
            <div class="border-t border-line p-4"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Simpan target</button>
                <span class="ml-2 text-xs text-muted">Kosongkan atau isi 0 untuk menghapus target.</span></div>
        @endif
    </form>
</div>
@endsection
