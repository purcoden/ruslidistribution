@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
    $company = $order->company;
    $supplier = $order->supplier;
    $cur = $order->currency;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $order->number }}</title>
<style>
    @page { margin: 18mm 16mm 20mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #1b1f24; line-height: 1.4; }
    h1 { font-size: 18pt; margin: 0; letter-spacing: -0.2pt; }
    .muted { color: #5d6670; }
    .head td { vertical-align: top; }
    table { width: 100%; border-collapse: collapse; }
    .lines { margin-top: 18pt; }
    .lines th { text-align: left; font-size: 8pt; text-transform: uppercase; letter-spacing: 0.4pt; color: #5d6670; border-bottom: 1.2pt solid #1b1f24; padding: 4pt 4pt; }
    .lines td { border-bottom: 0.6pt solid #d9dde2; padding: 5pt 4pt; vertical-align: top; }
    .num { text-align: right; white-space: nowrap; }
    .mono { font-family: DejaVu Sans Mono, monospace; font-size: 8.5pt; }
    .totals { width: 46%; margin-left: 54%; margin-top: 10pt; }
    .totals td { padding: 3pt 4pt; }
    .totals .grand td { border-top: 1.2pt solid #1b1f24; font-weight: bold; font-size: 11pt; padding-top: 5pt; }
    .box { margin-top: 16pt; padding: 8pt 10pt; background: #f4f5f7; }
    .label { font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.5pt; color: #5d6670; margin-bottom: 2pt; }
    footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7.5pt; color: #5d6670; }
</style>
</head>
<body>
<footer>{{ $order->number }} · {{ $company->legal_name ?: $company->name }}@if ($company->formattedAbn()) · ABN {{ $company->formattedAbn() }}@endif</footer>

<table class="head">
    <tr>
        <td style="width: 55%">
            <h1>Purchase order</h1>
            <div class="mono" style="font-size: 11pt; margin-top: 2pt">{{ $order->number }}@if ($order->revision) <span class="muted">(revision {{ $order->revision }})</span>@endif</div>
        </td>
        <td style="width: 45%; text-align: right">
            <strong>{{ $company->legal_name ?: $company->name }}</strong><br>
            @if ($company->legal_name && $company->legal_name !== $company->name)<span class="muted">trading as {{ $company->name }}</span><br>@endif
            @foreach ($company->addressLines() as $line){{ $line }}<br>@endforeach
            @if ($company->formattedAbn())ABN {{ $company->formattedAbn() }}<br>@endif
            {{ collect([$company->phone, $company->email])->filter()->join(' · ') }}
        </td>
    </tr>
</table>

<table class="head" style="margin-top: 16pt">
    <tr>
        <td style="width: 38%">
            <div class="label">Supplier</div>
            <strong>{{ $supplier->name }}</strong><br>
            @if ($supplier->contact_name)Attn: {{ $supplier->contact_name }}<br>@endif
            @foreach ($supplier->addressLines() as $line){{ $line }}<br>@endforeach
            @if ($supplier->formattedAbn())ABN {{ $supplier->formattedAbn() }}<br>@endif
            {{ $supplier->email }}
        </td>
        <td style="width: 32%">
            <div class="label">Deliver to</div>
            <strong>{{ $order->location->name }}</strong><br>
            {{ $order->location->address }}
        </td>
        <td style="width: 30%">
            <div class="label">Order date</div>{{ $order->order_date->format('j M Y') }}<br>
            @if ($order->expected_date)<div class="label" style="margin-top: 5pt">Required by</div>{{ $order->expected_date->format('j M Y') }}<br>@endif
            @if ($supplier->payment_terms_days !== null)<div class="label" style="margin-top: 5pt">Terms</div>{{ $supplier->payment_terms_days ? $supplier->payment_terms_days.' days' : 'Cash on delivery' }}<br>@endif
            <div class="label" style="margin-top: 5pt">Currency</div>{{ $cur }}
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
        <tr>
            <th style="width: 4%">#</th>
            <th>Item</th>
            <th class="num">Qty</th>
            <th class="num">Unit price</th>
            <th class="num">Disc.</th>
            <th class="num">Tax</th>
            <th class="num">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($order->lines as $i => $line)
            @php($code = $supplierCodes[$line->variant_id] ?? null)
            <tr>
                <td class="muted">{{ $i + 1 }}</td>
                <td>
                    {{ $line->variant->product->name }}@if ($line->variant->options) · {{ implode(' / ', $line->variant->options) }}@endif<br>
                    <span class="mono muted">{{ $line->variant->sku }}@if ($code) · Your code {{ $code }}@endif</span>
                </td>
                <td class="num">{{ StockLedger::qty($line->quantity) }} {{ $line->unit_name }}@if ($line->unit_factor > 1)<br><span class="muted">× {{ $line->unit_factor }}</span>@endif</td>
                <td class="num">{{ Money::format($line->price, $cur, (float) $line->price == round((float) $line->price, 2) ? 2 : 4) }}</td>
                <td class="num">{{ (float) $line->discount_percent ? rtrim(rtrim(number_format($line->discount_percent, 2), '0'), '.').'%' : '' }}</td>
                <td class="num">{{ $line->taxCode?->code }}</td>
                <td class="num">{{ Money::format($line->line_total, $cur) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td class="muted">Subtotal (ex GST)</td><td class="num">{{ Money::format($order->subtotal, $cur) }}</td></tr>
    <tr><td class="muted">GST</td><td class="num">{{ Money::format($order->tax_total, $cur) }}</td></tr>
    <tr class="grand"><td>Total</td><td class="num">{{ Money::format($order->total, $cur) }}</td></tr>
</table>

@if ($order->note)
    <div class="box"><div class="label">Notes</div>{!! nl2br(e($order->note)) !!}</div>
@endif

<p class="muted" style="margin-top: 16pt">Please quote {{ $order->number }} on all delivery notes and invoices. Contact: {{ $order->creator?->name }}{{ $order->creator?->email ? ', '.$order->creator->email : '' }}.</p>
</body>
</html>
