<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $report->title }}</title>
<style>
    @page { margin: 18mm 14mm 16mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #101828; line-height: 1.4; }
    .kop { width: 100%; border-collapse: collapse; border-bottom: 3px solid #0A3B1E; margin-bottom: 12px; }
    .kop td { vertical-align: middle; padding-bottom: 8px; }
    .kop .logo { width: 70px; }
    .kop img { height: 54px; }
    .kop .co { font-size: 15px; font-weight: bold; color: #0A3B1E; }
    .kop .grp { font-size: 9px; color: #475467; }
    .kop .print { text-align: right; font-size: 8px; color: #475467; }
    h1 { font-size: 14px; margin: 0 0 3px; text-transform: uppercase; }
    .lines { color: #475467; margin-bottom: 10px; }
    h2 { font-size: 11px; margin: 14px 0 4px; color: #0A3B1E; page-break-after: avoid; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    .note { color: #475467; font-style: italic; margin-bottom: 4px; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data th { background: #0A3B1E; color: #fff; text-align: left; padding: 4px 5px; font-size: 8px; }
    table.data td { padding: 4px 5px; border-bottom: 1px solid #D0D5DD; vertical-align: top; }
    table.data tr:nth-child(even) td { background: #F4F6F8; }
    .empty { padding: 8px; color: #475467; text-align: center; }
    .foot { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 8px; color: #475467; text-align: right; }
    .foot .pg:before { content: "Halaman " counter(page); }
</style>
</head>
<body>
<div class="foot">{{ $kop->name }} · {{ $report->title }} · <span class="pg"></span></div>

<table class="kop" role="presentation">
    <tr>
        @if (count($kop->logos) > 1)<td class="logo" style="width:auto; white-space:nowrap">@foreach ($kop->logos as $logo)<img src="{{ $logo }}" alt="Logo" style="height:46px; margin-right:6px">@endforeach</td>
        @elseif ($kop->logoDataUri)<td class="logo"><img src="{{ $kop->logoDataUri }}" alt="Logo {{ $kop->name }}"></td>@endif
        <td><div class="co">{{ $kop->name }}</div><div class="grp">{{ $kop->group }}</div></td>
        <td class="print">Dicetak oleh {{ $kop->printedBy }}<br>{{ $kop->printedAt }}</td>
    </tr>
</table>

<h1>{{ $report->title }}</h1>
<div class="lines">@foreach ($report->lines as $line){{ $line }}@if (! $loop->last)<br>@endif @endforeach</div>

@foreach ($sections as $section)
    <h2>{{ $section['heading'] }}</h2>
    @isset($section['note'])<div class="note">{{ $section['note'] }}</div>@endisset
    <table class="data">
        <thead><tr><th style="width:24px">No.</th>@foreach ($section['header'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($section['rows'] as $row)
                <tr><td>{{ $loop->iteration }}</td>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($section['header']) + 1 }}" class="empty">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
    </table>
@endforeach
</body>
</html>
