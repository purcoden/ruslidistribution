<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18mm 14mm 16mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #101828; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: middle; padding-bottom: 8px; border-bottom: 2px solid {{ $palette['rule'] }}; }
    .co { font-size: 14px; font-weight: bold; color: {{ $palette['dark'] }}; }
    .muted { color: #475467; }
    h1 { font-size: 15px; margin: 14px 0 2px; color: {{ $palette['dark'] }}; }
    .list th { background: {{ $palette['tint'] }}; color: {{ $palette['tintFg'] }}; text-align: left; padding: 6px; font-size: 9px; text-transform: uppercase; }
    .list td { padding: 7px 6px; border-bottom: 1px solid #e4e7ec; vertical-align: top; }
    .r { text-align: right; }
    .box { display: inline-block; width: 9px; height: 9px; border: 1px solid #101828; margin-right: 3px; vertical-align: middle; }
    .sign td { padding-top: 40px; text-align: center; width: 33%; }
    .line { border-top: 1px solid #101828; margin: 46px 16px 4px; }
</style>
</head>
<body>
<table class="head" role="presentation"><tr>
    <td style="width:60px">@if ($logo)<img src="{{ $logo }}" style="height:44px">@endif</td>
    <td><div class="co">{{ $company->legal_name ?: $company->name }}</div><div class="muted">Paket Rekomendasi Kandidat</div></td>
    <td class="r muted">Dicetak {{ $generatedAt->translatedFormat('j F Y') }}</td>
</tr></table>

<h1>{{ $job->title }}</h1>
<div class="muted">{{ \App\Modules\Recruitment\Models\JobPosting::TYPES[$job->employment_type] ?? '' }}@if ($job->location) · {{ $job->location }}@endif · {{ $applications->count() }} kandidat shortlist. Lembar ini untuk ditinjau dan ditandatangani; hasilnya dicatat HRD ke sistem.</div>

<table class="list" style="margin-top:12px">
    <thead><tr><th style="width:3%">No.</th><th style="width:19%">Kandidat</th><th style="width:7%" class="r">Skor</th><th style="width:25%">Hasil penyaringan</th><th style="width:26%">Catatan HRD</th><th style="width:20%">Keputusan</th></tr></thead>
    <tbody>
    @forelse ($applications as $a)
        @php($b = $a->score_breakdown ?? [])
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td><strong>{{ $a->candidate->name }}</strong><br><span class="muted">{{ $a->candidate->email }}<br>{{ $a->candidate->phone_e164 }}</span><br><span class="muted">Tahap: {{ $a->stageLabel() }}</span></td>
            <td class="r">{{ $a->score ?? '—' }}</td>
            <td>
                {{ $a->knockout_failed ? 'Tidak lolos penyaring' : 'Lolos penyaring' }}
                @if (! empty($b['must']['matched']))<br>Cocok: {{ str_replace('|', ' / ', implode(', ', array_slice($b['must']['matched'], 0, 6))) }}@endif
                @if (! empty($b['must']['missing']))<br>Belum ada: {{ str_replace('|', ' / ', implode(', ', array_slice($b['must']['missing'], 0, 6))) }}@endif
            </td>
            <td>@foreach ($a->events->take(2) as $e){{ $e->note }}<br>@endforeach</td>
            <td>
                @if ($a->decision)
                    <strong>{{ \App\Modules\Recruitment\Models\Application::DECISIONS[$a->decision] }}</strong><br><span class="muted">dicatat HRD, diputuskan {{ $a->decision_on?->translatedFormat('j M Y') }}</span>
                @else
                    <span class="box"></span>Setuju<br><span class="box"></span>Tolak<br><span class="box"></span>Tahan
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted" style="text-align:center;padding:18px">Belum ada kandidat di tahap Shortlist, Interview, atau Offer.</td></tr>
    @endforelse
    </tbody>
</table>

<table class="sign" role="presentation"><tr>
    <td><div class="line"></div>Disusun oleh HRD</td>
    <td><div class="line"></div>Diperiksa</td>
    <td><div class="line"></div>Disetujui Management</td>
</tr></table>
</body>
</html>
