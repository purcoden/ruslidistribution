@extends('layouts.app')

@section('title', 'Dashboard')
@section('mobile_bar', 'hidden')

@section('content')
@php($rp = fn ($v) => \App\Support\Rupiah::format($v))
@php($rc = fn ($v) => \App\Support\Rupiah::compact($v))

@if (! $showAnalytics)
    <section class="rounded-xl border border-line bg-white p-5 text-sm text-muted">Role Anda belum punya akses ke ringkasan dashboard.</section>
@else

{{-- ======================= MOBILE: beranda aplikasi ======================= --}}
<div class="-mx-4 -mt-5 flex flex-col lg:hidden">
    <header class="flex items-start gap-3 bg-brand-900 px-5 pb-[72px] pt-7 text-white">
        <img src="{{ asset($activeCompany->logo_path) }}" alt="" class="size-12 shrink-0 rounded-[14px] bg-white object-contain p-[3px]">
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="text-[13px] text-brand-text">{{ now()->translatedFormat('l, j F') }}</span>
            <h1 class="text-[22px] font-bold">{{ now()->hour < 11 ? 'Pagi' : (now()->hour < 15 ? 'Siang' : (now()->hour < 18 ? 'Sore' : 'Malam')) }}, {{ $firstName }}</h1>
            <span class="text-[13px] text-brand-text">{{ $activeCompany->name }} · {{ $branchName }}</span>
        </div>
        <button type="button" @click="menu = true" aria-label="Buka menu" class="flex size-11 items-center justify-center rounded-full bg-brand-800 text-white">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
        <a href="{{ route('notifications.index') }}" aria-label="Notifikasi" class="relative flex size-11 items-center justify-center rounded-full bg-brand-800 text-white">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 17V11a6 6 0 0112 0v6l2 2H4zM10 21h4"/></svg>
            <span x-data="notifications('{{ route('notifications.summary') }}')" x-show="unread > 0" x-cloak x-text="unread > 9 ? '9+' : unread" class="absolute right-1.5 top-1.5 min-w-4 rounded-full bg-accent px-1 text-center text-[10px] font-bold leading-4 text-brand-900"></span>
        </a>
    </header>

    <div class="-mt-[52px] flex flex-col gap-5 px-4 pb-6">
        <section class="flex flex-col gap-3.5 rounded-2xl bg-white p-4 shadow-[0_2px_8px_rgba(16,24,40,0.08)]">
            <div><h2 class="text-[15px] font-semibold">Target minggu ini</h2><span class="text-xs text-muted">Minggu {{ now()->isoWeek }}</span></div>
            @foreach ($weekly as $t)
                <div class="flex flex-col gap-1.5">
                    <div class="flex justify-between text-[13px]"><span class="text-[#344054]">{{ $t['label'] }}</span><span class="font-semibold">{{ $t['done'] }} / {{ $t['goal'] ?: '—' }}</span></div>
                    <div class="h-2 rounded bg-[#EEF1F5]"><div class="h-2 rounded bg-brand-500" style="width: {{ $t['goal'] > 0 ? min(100, round($t['done'] / $t['goal'] * 100)) : 0 }}%"></div></div>
                </div>
            @endforeach
        </section>

        <section aria-label="Aksi cepat" class="grid grid-cols-4 gap-2">
            @foreach ([['Check-in', $checkInUrl, 'M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z', 'visits.view'], ['Lead baru', route('opportunities.create'), 'M12 5v14M5 12h14', 'pipeline.create'], ['Quotation', route('quotations.create'), 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6', 'quotations.create'], ['Blast', route('campaigns.create'), 'M21 3L3 10l7 3 3 7zM10 13l5-5', 'campaigns.create']] as [$label, $url, $icon, $perm])
                @can($perm)
                    <a href="{{ $url }}" class="flex flex-col items-center gap-1.5 text-center text-xs font-medium text-ink">
                        <span class="flex size-14 items-center justify-center rounded-2xl border border-line bg-white text-brand-600"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg></span>{{ $label }}
                    </a>
                @endcan
            @endforeach
        </section>

        <section class="flex flex-col gap-2.5">
            <div><h2 class="text-base font-semibold">Agenda hari ini</h2><span class="text-[13px] text-muted">{{ $agenda->count() }} kegiatan</span></div>
            @forelse ($agenda as $g)
                <a href="{{ $g['url'] }}" class="flex items-center gap-3 rounded-[14px] border border-line bg-white p-3.5 text-ink">
                    <span class="w-[52px] shrink-0 rounded-[10px] bg-canvas py-2 text-center text-[13px] font-medium">{{ $g['time']->format('H.i') }}</span>
                    <span class="flex min-w-0 flex-col gap-0.5">
                        <span @class(['text-xs font-semibold', 'text-[#085D3A]' => $g['tone'] === 'done', 'text-brand-700' => in_array($g['tone'], ['plan', 'task']), 'text-[#93370D]' => $g['tone'] === 'late'])>{{ $g['type'] }}</span>
                        <span class="truncate text-[15px] font-semibold">{{ $g['title'] }}</span>
                        <span class="truncate text-[13px] text-muted">{{ $g['detail'] }}</span>
                    </span>
                </a>
            @empty
                <p class="rounded-[14px] border border-line bg-white p-5 text-center text-sm text-muted">Tidak ada kegiatan hari ini.</p>
            @endforelse
        </section>

        @if ($replies->isNotEmpty())
            <section class="flex flex-col gap-2.5">
                <h2 class="text-base font-semibold">Balasan WhatsApp baru</h2>
                <div class="overflow-hidden rounded-[14px] border border-line bg-white">
                    @foreach ($replies as $r)
                        <a href="{{ route('wa-inbox.index') }}" class="flex items-start gap-3 border-b border-[#F0F2F5] p-3.5 text-ink last:border-0">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#DCFAE6] text-[13px] font-semibold text-[#085D3A]">{{ collect(preg_split('/\s+/', $r->contact?->name ?? '?'))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') }}</span>
                            <span class="flex min-w-0 flex-col gap-0.5">
                                <span class="flex gap-2"><span class="text-sm font-semibold">{{ $r->contact?->name ?? '+'.$r->from_e164 }}</span><span class="text-xs text-muted">{{ $r->received_at->format('H.i') }}</span></span>
                                <span class="text-xs text-muted">{{ $r->customer?->name }}</span>
                                <span class="truncate text-[13px] text-[#344054]">{{ $r->body }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</div>

{{-- ======================= DESKTOP ======================= --}}
<div class="mx-auto hidden max-w-[1180px] flex-col gap-5 lg:flex">
    <header class="flex flex-wrap items-center gap-4">
        <div class="flex min-w-72 flex-1 flex-col gap-0.5">
            <h1 class="text-2xl font-bold tracking-tight">Dashboard</h1>
            <span class="text-sm text-muted">Ringkasan penjualan dan aktivitas lapangan · {{ $activeCompany->name }}</span>
        </div>
        <nav class="flex items-center gap-1 rounded-lg border border-line bg-white p-0.5 text-sm" aria-label="Periode">
            <a href="{{ route('dashboard', array_filter(['month' => $prev, 'branch' => $branchId])) }}" class="flex min-h-10 items-center rounded-md px-3 hover:bg-canvas" aria-label="Bulan sebelumnya">‹</a>
            <span class="px-2 font-semibold">{{ $period->from->translatedFormat('F Y') }}</span>
            <a href="{{ route('dashboard', array_filter(['month' => $next, 'branch' => $branchId])) }}" class="flex min-h-10 items-center rounded-md px-3 hover:bg-canvas" aria-label="Bulan berikutnya">›</a>
        </nav>
        <form method="GET" action="{{ route('dashboard') }}" class="flex items-center gap-2" aria-label="Filter cabang">
            <input type="hidden" name="month" value="{{ $period->from->format('Y-m') }}">
            <label class="sr-only" for="dash-branch">Cabang</label>
            <select id="dash-branch" name="branch" @change="$el.form.requestSubmit()" x-data class="h-11 rounded-lg border border-line bg-white px-3 text-sm">
                <option value="">Semua cabang</option>
                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach
            </select>
        </form>
        @if ($switchCompanies->count() > 1)
            <form method="POST" action="{{ route('company.switch') }}" class="flex items-center gap-2" aria-label="Ganti perusahaan">
                @csrf
                <label class="sr-only" for="dash-company">Perusahaan</label>
                <select id="dash-company" name="company_id" @change="$el.form.requestSubmit()" x-data class="h-11 rounded-lg border border-line bg-white px-3 text-sm">
                    @foreach ($switchCompanies as $c)<option value="{{ $c->id }}" @selected($c->id === $activeCompany->id)>{{ $c->name }}</option>@endforeach
                </select>
            </form>
        @endif
        @can('reports.view')<a href="{{ route('reports.index') }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Export laporan</a>@endcan
    </header>

    <section class="grid grid-cols-5 gap-4" aria-label="Ringkasan">
        <div class="rounded-xl border border-line bg-white p-4"><div class="text-xs text-muted">Total Leads</div><div class="mt-1 text-[28px] font-bold leading-tight">{{ $kpis['total_leads'] }}</div><div class="mt-1 text-xs text-muted">Seluruh tahap</div></div>
        <div class="rounded-xl border border-line bg-white p-4"><div class="text-xs text-muted">Prospek Aktif</div><div class="mt-1 text-[28px] font-bold leading-tight">{{ $kpis['active'] }}</div><div class="mt-1 text-xs text-muted">Belum Closed Won / Lost</div></div>
        <div class="rounded-xl border border-line bg-white p-4"><div class="text-xs text-muted">Quotation Terkirim</div><div class="mt-1 text-[28px] font-bold leading-tight">{{ $kpis['quotations_sent'] }}</div><div class="mt-1 text-xs text-muted">{{ $kpis['quotations_pending'] }} menunggu approval</div></div>
        <div class="rounded-xl border border-line bg-white p-4"><div class="text-xs text-muted">Closing Rate</div><div class="mt-1 text-[28px] font-bold leading-tight">{{ $kpis['closing_rate'] !== null ? str_replace('.', ',', $kpis['closing_rate']).'%' : '—' }}</div><div class="mt-1 text-xs text-muted">{{ $kpis['won'] }} won dari {{ $kpis['closed'] }} closed</div></div>
        <div class="rounded-xl border border-line bg-white p-4"><div class="text-xs text-muted">Revenue Pipeline</div><div class="mt-1 font-mono text-[26px] font-bold leading-tight">{{ $rc($kpis['pipeline_value']) }}</div><div class="mt-1 text-xs text-muted">Visit, Quotation, Negotiation</div></div>
    </section>

    @if (count($companyComparison) > 1)
        <section class="rounded-xl border border-line bg-white p-5">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-semibold">Perbandingan perusahaan</h2>@can('companies.view')<a href="{{ route('companies.index') }}" class="text-sm font-medium text-brand-600 underline">Kelola perusahaan</a>@endcan</div>
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-muted"><tr><th class="w-10 py-1 pr-3">No.</th><th class="py-1 pr-3">Perusahaan</th><th class="pr-3">Leads</th><th class="pr-3">Prospek</th><th class="pr-3">Quotation</th><th class="pr-3">Closed Won</th><th class="pr-3">Closing rate</th><th class="text-right">Revenue pipeline</th></tr></thead>
                <tbody>@foreach ($companyComparison as $row)
                    <tr class="border-t border-line"><td class="py-2.5 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2.5 pr-3"><span class="flex items-center gap-2 font-semibold"><img src="{{ asset($row['company']->logo_path) }}" alt="" class="size-6 object-contain">{{ $row['company']->name }}</span></td>
                        <td class="pr-3">{{ $row['leads'] }}</td><td class="pr-3">{{ $row['active'] }}</td><td class="pr-3">{{ $row['quotations'] }}</td><td class="pr-3 font-bold">{{ $row['won'] }}</td>
                        <td class="pr-3">{{ $row['rate'] !== null ? str_replace('.', ',', $row['rate']).'%' : '—' }}</td><td class="text-right font-mono">{{ $rc($row['pipeline']) }}</td></tr>
                @endforeach</tbody>
            </table>
        </section>
    @endif

    <div class="grid grid-cols-[1.6fr_1fr] gap-5">
        <section class="rounded-xl border border-line bg-white p-5">
            <div class="flex items-baseline justify-between"><h2 class="font-semibold">Kunjungan sales per hari</h2><span class="text-xs text-muted">Total {{ collect($visitsPerDay)->sum('count') }} kunjungan terverifikasi GPS · 2 minggu terakhir</span></div>
            @php($maxVisits = max(1, collect($visitsPerDay)->max('count')))
            <div class="mt-4 flex h-44 items-end gap-2" role="img" aria-label="Grafik kunjungan per hari">
                @foreach ($visitsPerDay as $d)
                    <div class="flex flex-1 flex-col items-center gap-1">
                        <span class="text-[11px] font-semibold">{{ $d['count'] ?: '' }}</span>
                        <div class="w-full rounded-t bg-brand-500" style="height: {{ max(3, round($d['count'] / $maxVisits * 120)) }}px"></div>
                        <span class="text-[11px] text-muted">{{ mb_substr($d['day']->translatedFormat('D'), 0, 3) }}</span>
                    </div>
                @endforeach
            </div>
        </section>
        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Pipeline per tahap</h2>
            @php($maxStage = max(1, collect($stages)->max('count')))
            <ul class="flex flex-col gap-2.5">@foreach ($stages as $row)
                <li><div class="flex justify-between text-[13px]"><span>{{ $row['stage']->label() }}</span><span class="font-semibold">{{ $row['count'] }}</span></div>
                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-canvas"><div class="h-full rounded-full {{ $row['stage']->value === 'lost' ? 'bg-[#98A2B3]' : 'bg-brand-500' }}" style="width: {{ round($row['count'] / $maxStage * 100) }}%"></div></div></li>
            @endforeach</ul>
        </section>
    </div>

    <div class="grid grid-cols-[1.6fr_1fr] gap-5">
        <section class="rounded-xl border border-line bg-white p-5">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-semibold">Performa campaign blast</h2>@can('campaigns.view')<a href="{{ route('campaigns.index') }}" class="text-sm font-medium text-brand-600 underline">Lihat semua</a>@endcan</div>
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-muted"><tr><th class="w-10 py-1 pr-3">No.</th><th class="py-1 pr-3">Campaign</th><th class="pr-3">Channel</th><th class="pr-3">Terkirim</th><th class="pr-3">Dibuka</th><th>Dibalas</th></tr></thead>
                <tbody>@forelse ($campaigns as $c)
                    <tr class="border-t border-line"><td class="py-2.5 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2.5 pr-3 font-semibold"><a href="{{ route('campaigns.show', $c['campaign']) }}" class="hover:underline">{{ $c['campaign']->name }}</a></td>
                        <td class="pr-3"><span class="rounded bg-canvas px-2 py-0.5 text-xs font-semibold">{{ $c['campaign']->channel->label() }}</span></td>
                        <td class="pr-3">{{ $c['sent'] }} <span class="text-xs text-muted">{{ $c['sent_pct'] }}%</span></td><td class="pr-3">{{ $c['read'] }} <span class="text-xs text-muted">{{ str_replace('.', ',', $c['read_pct']) }}%</span></td><td>{{ $c['replied'] }} <span class="text-xs text-muted">{{ str_replace('.', ',', $c['replied_pct']) }}%</span></td></tr>
                @empty<tr><td colspan="6" class="py-6 text-center text-muted">Belum ada campaign berjalan.</td></tr>@endforelse</tbody>
            </table>
            <p class="mt-3 text-xs text-muted">Angka “Dibuka” hanya menghitung penerima yang mengaktifkan tanda dibaca.</p>
        </section>

        <section class="rounded-xl border border-line bg-white p-5">
            <h2 class="mb-3 font-semibold">Menunggu persetujuan Anda</h2>
            <ul class="flex flex-col gap-3">
                @forelse ($approvals as $a)
                    <li class="rounded-xl border border-line p-3">
                        <div class="flex items-center justify-between"><span @class(['rounded px-2 py-0.5 text-[11px] font-semibold', 'bg-amber-100 text-amber-900' => $a['tone'] === 'amber', 'bg-sky-100 text-sky-900' => $a['tone'] === 'sky', 'bg-violet-100 text-violet-900' => $a['tone'] === 'violet'])>{{ $a['type'] }}</span><span class="text-xs text-muted">{{ $a['at']->diffForHumans() }}</span></div>
                        <div class="mt-1.5 text-sm font-semibold">{{ $a['title'] }}</div>
                        <div class="text-xs text-muted">{{ $a['detail'] }}</div>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <form method="POST" action="{{ $a['approve'] }}">@csrf @method($a['method'])<input type="hidden" name="decision" value="approve"><button class="min-h-10 w-full rounded-lg bg-brand-600 text-sm font-semibold text-white hover:bg-brand-700">Setujui</button></form>
                            <a href="{{ $a['review'] }}" class="flex min-h-10 items-center justify-center rounded-lg border border-line text-sm font-medium">Tinjau</a>
                        </div>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-muted">Tidak ada yang menunggu persetujuan Anda.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <div class="grid grid-cols-[1.6fr_1fr] gap-5">
        <section class="rounded-xl border border-line bg-white p-5">
            <div class="mb-3 flex items-baseline justify-between"><h2 class="font-semibold">{{ count($leaderboard) > 0 ? 'Kinerja sales bulan ini' : 'Target bulan ini' }}</h2><span class="text-sm text-muted">Total omzet won <span class="font-mono font-semibold text-ink">{{ $rp($summary['revenue']) }}</span></span></div>
            @if (count($leaderboard) > 0)
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-muted"><tr><th class="w-10 py-1 pr-3">No.</th><th class="py-1 pr-3">Sales</th><th class="pr-3 text-right">Omzet</th><th class="pr-3 text-right">Target</th><th class="pr-3 text-right">Kunjungan</th><th class="text-right">Quotation</th></tr></thead>
                    <tbody>@foreach ($leaderboard as $row)
                        <tr class="border-t border-line"><td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-3 font-medium">{{ $row['name'] }}</td><td class="pr-3 text-right font-mono">{{ $rp($row['revenue']) }}</td>
                            <td class="pr-3 text-right font-mono text-muted">{{ $row['target'] > 0 ? round($row['revenue'] / $row['target'] * 100).'%' : '—' }}</td><td class="pr-3 text-right font-mono">{{ $row['visits'] }}</td><td class="text-right font-mono">{{ $row['quotations'] }}</td></tr>
                    @endforeach</tbody>
                </table>
            @else
                <div class="grid grid-cols-4 gap-4">
                    @foreach ($metrics as $m)
                        <div><div class="text-xs text-muted">{{ $m->label() }}</div><div class="mt-1 font-mono text-lg font-bold">{{ $m->format($summary['totals'][$m->value]) }}</div><x-progress :value="$summary['totals'][$m->value]" :target="$summary['targets'][$m->value]" /></div>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="rounded-xl border border-line bg-white p-5">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-semibold">Peringatan integritas GPS</h2>@can('visits.view')<a href="{{ route('visits.index', ['tab' => 'review']) }}" class="text-sm font-medium text-brand-600 underline">Buka kunjungan</a>@endcan</div>
            <ul class="flex flex-col gap-2.5">
                @forelse ($integrity as $v)
                    <li><a href="{{ route('visits.show', $v) }}" class="block rounded-lg border border-red-200 bg-red-50 p-3 hover:bg-red-100">
                        <div class="text-sm font-semibold text-red-900">{{ $v->customer->name }} · {{ $v->user->name }}</div>
                        <div class="text-xs text-red-800">{{ $v->flags->map(fn ($f) => $f->rule->label())->join(', ') }}</div></a></li>
                @empty
                    <li class="py-6 text-center text-sm text-muted">Tidak ada kunjungan yang ditandai.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <section class="rounded-xl border border-line bg-white p-5">
        <h2 class="mb-3 font-semibold">Lead per sumber <span class="text-sm font-normal text-muted">· lead dibuat {{ $period->from->translatedFormat('F Y') }}</span></h2>
        <table class="w-full text-left text-sm">
            <thead class="text-xs text-muted"><tr><th class="w-10 py-1 pr-3">No.</th><th class="py-1 pr-3">Sumber</th><th class="pr-3 text-right">Lead</th><th class="pr-3 text-right">Won</th><th class="pr-3 text-right">Win rate</th><th class="text-right">Omzet</th></tr></thead>
            <tbody>@forelse ($sources as $s)
                <tr class="border-t border-line"><td class="py-2 pr-3 tabular-nums text-muted">{{ $loop->iteration }}</td><td class="py-2 pr-3">{{ $s['name'] }}</td><td class="pr-3 text-right font-mono">{{ $s['leads'] }}</td><td class="pr-3 text-right font-mono">{{ $s['won'] }}</td><td class="pr-3 text-right font-mono">{{ $s['win_rate'] !== null ? $s['win_rate'].'%' : '—' }}</td><td class="text-right font-mono">{{ $rp($s['revenue']) }}</td></tr>
            @empty<tr><td colspan="6" class="py-6 text-center text-muted">Belum ada lead bulan ini.</td></tr>@endforelse</tbody>
        </table>
    </section>
</div>
@endif
@endsection
