<!DOCTYPE html>
<html lang="en-AU">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Receipt {{ $order->number }}</title>
<style>
    @page { size: 80mm auto; margin: 4mm; }
    body { font: 12px/1.35 ui-monospace, Menlo, Consolas, monospace; color: #000; max-width: 72mm; margin: 0 auto; padding: 8px; }
    h1 { font-size: 14px; margin: 0; text-align: center; } .c { text-align: center; } .r { text-align: right; }
    table { width: 100%; border-collapse: collapse; } td { vertical-align: top; padding: 1px 0; }
    hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
    .noprint button { width: 100%; min-height: 44px; margin-top: 10px; font-size: 14px; }
    @media print { .noprint { display: none; } }
</style>
</head>
<body>
@php use App\Support\Money; use App\Modules\Inventory\Support\StockLedger; @endphp
<h1>{{ $company->name }}</h1>
<p class="c">@foreach ($company->addressLines() as $line){{ $line }}<br>@endforeach @if ($company->abn)ABN {{ $company->formattedAbn() }}@endif</p>
<p class="c"><strong>{{ $company->gst_registered ? 'TAX INVOICE' : 'RECEIPT' }}</strong><br>{{ $invoice->number }} · {{ $order->number }}<br>{{ $order->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>
@if ($invoice->customer_name)<p>Customer: {{ $invoice->customer_name }}@if ($invoice->customer_abn) (ABN {{ $invoice->customer_abn }})@endif</p>@endif
<hr>
<table>
@foreach ($invoice->lines as $l)
    <tr><td colspan="2">{{ $l->description }}</td></tr>
    <tr><td>{{ StockLedger::qty($l->quantity) }} {{ $l->unit_name }} × {{ Money::format($l->unit_price) }}</td><td class="r">{{ Money::format($l->total) }}</td></tr>
    @if ((float) $l->deal_discount > 0)<tr><td colspan="2">{{ $l->deal_label }}: −{{ Money::format($l->deal_discount) }}</td></tr>@endif
@endforeach
</table>
<hr>
<table>
    @if ($invoice->gst > 0)<tr><td>Subtotal</td><td class="r">{{ Money::format($invoice->subtotal) }}</td></tr><tr><td>GST included</td><td class="r">{{ Money::format($invoice->gst) }}</td></tr>@endif
    <tr><td><strong>Total</strong></td><td class="r"><strong>{{ Money::format($invoice->total) }}</strong></td></tr>
    @foreach ($payments as $p)<tr><td>{{ $methods[$p->method] }}</td><td class="r">{{ Money::format($p->amount) }}</td></tr>@endforeach
</table>
<hr><p class="c">Thank you</p>
<div class="noprint"><button type="button" onclick="window.print()">Print</button></div>
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body>
</html>
