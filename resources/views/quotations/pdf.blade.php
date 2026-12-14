<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 22mm 16mm 18mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #101828; line-height: 1.45; }
    .muted { color: #475467; }
    .head { width: 100%; border-bottom: 3px solid {{ $palette['rule'] }}; padding-bottom: 10px; margin-bottom: 14px; }
    .head td { vertical-align: middle; }
    .logo { height: 52px; }
    .co { font-size: 15px; font-weight: bold; color: {{ $palette['dark'] }}; }
    .addr { text-align: right; font-size: 9px; color: #475467; line-height: 1.5; }
    h1 { font-size: 19px; margin: 0 0 2px; }
    .title { width: 100%; margin-bottom: 10px; }
    .title td { vertical-align: bottom; }
    .meta td { padding: 1px 0 1px 12px; font-size: 9px; }
    .meta .k { color: #475467; }
    .parties { width: 100%; background: #F4F6F8; margin-bottom: 12px; }
    .parties td { width: 50%; vertical-align: top; padding: 9px 12px; font-size: 9px; }
    .parties strong { font-size: 11px; }
    table.items { width: 100%; border-collapse: collapse; }
    table.items th { background: {{ $palette['dark'] }}; color: #fff; text-align: left; padding: 6px 8px; font-size: 9px; }
    table.items td { padding: 6px 8px; border-bottom: 1px solid #D0D5DD; vertical-align: top; }
    .r, table.items th.r { text-align: right; white-space: nowrap; }
    table.sum { width: 46%; margin-left: 54%; margin-top: 8px; border-collapse: collapse; }
    table.sum td { padding: 2px 8px; }
    table.sum tr.total td { background: {{ $palette['tint'] }}; color: {{ $palette['tintFg'] }}; border-top: 2px solid {{ $palette['rule'] }}; font-weight: bold; font-size: 11px; padding-top: 5px; padding-bottom: 5px; }
    .box { margin-top: 14px; }
    .box h2 { font-size: 10px; margin: 0 0 3px; color: {{ $palette['dark'] }}; }
    .sign { margin-top: 26px; width: 100%; }
    .sign td { width: 50%; vertical-align: top; }
    .line { margin-top: 46px; border-top: 1px solid #101828; width: 170px; padding-top: 2px; }
</style>
</head>
<body>
@php
    $rp = fn ($v) => $quotation->currency->format($v);
    $hidePrices = $quotation->pdfOption('hide_unit_prices');
    $groups = $quotation->items->groupBy(fn ($i) => $i->section?->title ?? '');
    $foreignLines = $quotation->items->filter(fn ($i) => $i->lineCurrency($quotation) !== $quotation->currency);
    $fxInDoc = $foreignLines->sum(fn ($i) => $i->lineTotalInDocument($quotation));
    $foreignTotals = $quotation->foreignTotals();
    $n = 0;
@endphp
<table class="head"><tr>
    <td style="width:62px">@if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif</td>
    <td><div class="co">{{ $company->legal_name ?: $company->name }}</div><div class="muted">International Freight Forwarding · Customs Clearance · Trucking</div></td>
    <td class="addr">@if ($branch)Cabang {{ $branch->name }}@endif</td>
</tr></table>

<table class="title"><tr>
    <td><h1>Penawaran Harga</h1><div>{{ $quotation->title }}</div></td>
    <td><table class="meta" style="margin-left:auto">
        <tr><td class="k">Nomor</td><td><strong>{{ $quotation->number }}</strong></td></tr>
        <tr><td class="k">Tanggal</td><td>{{ ($quotation->sent_at ?? $quotation->created_at)->translatedFormat('j F Y') }}</td></tr>
        <tr><td class="k">Berlaku sampai</td><td>{{ $quotation->valid_until->translatedFormat('j F Y') }}</td></tr>
        @if ($quotation->incoterm)<tr><td class="k">Incoterms</td><td>{{ $quotation->incoterm }}{{ $quotation->incoterm_place ? ' '.$quotation->incoterm_place : '' }}</td></tr>@endif
        @if (! $quotation->currency->isBase())<tr><td class="k">Mata uang</td><td>{{ $quotation->currency->value }}</td></tr>@endif
    </table></td>
</tr></table>

<table class="parties"><tr>
    <td><span class="muted">Kepada</span><br><strong>{{ $quotation->customer->name }}</strong>@if ($quotation->customer->primaryContact)<br>U.p. {{ $quotation->customer->primaryContact->name }}@if ($quotation->customer->primaryContact->job_title), {{ $quotation->customer->primaryContact->job_title }}@endif @endif @if ($quotation->customer->address)<br><span class="muted">{{ $quotation->customer->address }}</span>@endif</td>
    <td><span class="muted">Dari</span><br><strong>{{ $quotation->owner->name }}</strong><br>Sales Executive @if ($branch), Cabang {{ $branch->name }}@endif<br><span class="muted">{{ $company->name }}</span></td>
</tr></table>


<table class="items">
    <thead><tr><th style="width:4%">No</th><th>Deskripsi</th><th class="r">Jumlah</th>@unless ($hidePrices)<th class="r">Harga satuan</th>@endunless<th class="r">Jumlah harga</th></tr></thead>
    @foreach ($groups as $title => $rows)
        <tbody>
        @if ($title !== '')
            <tr><td colspan="{{ $hidePrices ? 4 : 5 }}" style="background:{{ $palette['tint'] }};color:{{ $palette['tintFg'] }};font-weight:bold;padding:5px 8px;border-bottom:1px solid {{ $palette['rule'] }}">{{ $title }}@if ($quotation->pdfOption('section_subtotals'))<span style="float:right;font-weight:normal">{{ $rp($rows->sum(fn ($i) => $i->lineTotalInDocument($quotation))) }}</span>@endif</td></tr>
        @endif
        @foreach ($rows as $item)
            @php($lc = $item->lineCurrency($quotation))
            <tr><td>{{ ++$n }}</td><td>{{ $item->description }}</td>
                <td class="r">{{ rtrim(rtrim(number_format($item->qty, 2, ',', '.'), '0'), ',') }} {{ $item->unit }}</td>
                @unless ($hidePrices)<td class="r">{{ $lc->format($item->unit_price) }}</td>@endunless
                <td class="r">{{ $lc->format($item->lineTotal()) }}</td></tr>
        @endforeach
        </tbody>
    @endforeach
</table>

<table class="sum">
    @if ($quotation->hasForeignLines() && $quotation->pdfOption('combined_total'))
        <tr><td>Subtotal {{ $quotation->currency->value }}</td><td class="r">{{ $rp($quotation->subtotal - $fxInDoc) }}</td></tr>
        @foreach ($foreignTotals as $f)
            <tr><td>Subtotal {{ $f['currency']->value }}</td><td class="r">{{ $f['currency']->format($f['minor']) }}</td></tr>
            <tr><td>{{ $f['currency']->value }} dalam IDR (kurs {{ number_format($f['rate'], 0, ',', '.') }})</td><td class="r">{{ $rp($f['base']) }}</td></tr>
        @endforeach
    @else
        <tr><td>Subtotal</td><td class="r">{{ $rp($quotation->subtotal) }}</td></tr>
    @endif
    @if ($quotation->discount > 0)<tr><td>Diskon</td><td class="r">-{{ $rp($quotation->discount) }}</td></tr>@endif
    @if ($quotation->tax > 0)<tr><td>PPN {{ rtrim(rtrim(number_format($quotation->tax_rate, 2), '0'), '.') }}%</td><td class="r">{{ $rp($quotation->tax) }}</td></tr>@endif
    <tr class="total"><td>Total</td><td class="r">{{ $rp($quotation->total) }}</td></tr>
</table>

@if ($quotation->terms)
    <div class="box"><h2>Syarat &amp; ketentuan</h2><div style="white-space:pre-line">{{ $quotation->terms }}</div></div>
@endif

@if ($quotation->pdfOption('signature'))
<table class="sign"><tr><td></td><td>Hormat kami,<br>{{ $company->name }}<div class="line">{{ $quotation->owner->name }}</div></td></tr></table>
@endif
</body>
</html>
