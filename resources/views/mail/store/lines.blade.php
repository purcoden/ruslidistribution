@php $cell = "font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:14px;line-height:150%;color:#3c3c3c;border:1px solid #e5e5e5;padding:12px;vertical-align:middle;"; @endphp
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;border:1px solid #e5e5e5;margin:0 0 32px;">
    <thead><tr>
        <th align="left" style="{{ $cell }}">Product</th><th align="left" style="{{ $cell }}">Quantity</th><th align="right" style="{{ $cell }}">Price</th>
    </tr></thead>
    <tbody>
    @foreach ($lines as $line)
        <tr>
            <td align="left" style="{{ $cell }}word-break:break-word;">{{ $line['name'] }}@if ($line['sku'] !== 'DELIVERY') <span style="color:#6b6b6b;">({{ $line['sku'] }})</span>@endif @if ($line['deal'])<br><span style="font-size:12px;color:#6b6b6b;">{{ $line['deal'] }}</span>@endif</td>
            <td align="left" style="{{ $cell }}">{{ $line['quantity'] }}</td>
            <td align="right" style="{{ $cell }}white-space:nowrap;">{{ $line['amount'] }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot>
    @foreach ($totals as [$label, $value])
        <tr><th colspan="2" align="left" style="{{ $cell }}@if ($loop->first)border-top-width:4px;@endif">{{ $label }}:</th><td align="right" style="{{ $cell }}@if ($loop->first)border-top-width:4px;@endif @if ($label === 'Total')font-weight:bold;@endif">{{ $value }}</td></tr>
    @endforeach
    @isset($extra)@foreach ($extra as [$label, $value])
        <tr><th colspan="2" align="left" style="{{ $cell }}">{{ $label }}:</th><td align="right" style="{{ $cell }}">{{ $value }}</td></tr>
    @endforeach @endisset
    </tfoot>
</table>
