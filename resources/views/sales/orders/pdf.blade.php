<!DOCTYPE html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<title>Order {{ $order->number }}</title>
<style>
    @page { margin: 18mm 15mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #111827; }
    h1 { font-size: 17pt; margin: 0 0 2mm; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-size: 8pt; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 2mm 1.5mm; }
    td { padding: 2mm 1.5mm; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
    .r { text-align: right; white-space: nowrap; }
    .box { width: 48%; vertical-align: top; }
    .totals { width: 60mm; margin-left: auto; margin-top: 4mm; }
    .totals td { border: 0; padding: 1mm 1.5mm; }
</style>
</head>
<body>
@php use App\Support\Money; use App\Modules\Inventory\Support\StockLedger; @endphp
<table style="margin-bottom:6mm">
    <tr>
        <td class="box" style="border:0;padding:0">
            <strong style="font-size:12pt">{{ $company->name }}</strong><br>
            @foreach ($company->addressLines() as $line){{ $line }}<br>@endforeach
            @if ($company->abn)ABN {{ $company->formattedAbn() }}<br>@endif
            {{ $company->phone }} {{ $company->email }}
        </td>
        <td class="box r" style="border:0;padding:0;text-align:right">
            <h1>Order confirmation</h1>
            <strong>{{ $order->number }}</strong><br>
            <span class="muted">Date {{ $order->order_date->format('d/m/Y') }}</span>
        </td>
    </tr>
</table>

<table style="margin-bottom:6mm">
    <tr>
        <td class="box" style="border:0;padding:0">
            <span class="muted">Customer</span><br><strong>{{ $order->customer?->name ?? 'Walk-in customer' }}</strong>
            @if ($order->customer?->abn)<br>ABN {{ $order->customer->formattedAbn() }}@endif
            @if ($order->customer_reference)<br>Your PO {{ $order->customer_reference }}@endif
        </td>
        <td class="box" style="border:0;padding:0">
            <span class="muted">Deliver to</span><br>@if ($order->destinations->count() > 1){{ $order->destinations->count() }} addresses, listed below @elseif ($to = $order->destinations->first())<strong>{{ $to->recipient }}</strong><br>{{ $to->oneLine() }}@if ($to->contact())<br>{{ $to->contact() }}@endif @else{{ $order->delivery_method === 'pickup' ? 'Pick-up' : ($order->delivery_address ?? 'To be confirmed') }}@endif
            @if ($order->delivery_instructions)<br><span class="muted">{{ $order->delivery_instructions }}</span>@endif
            <br><span class="muted">Delivery date:</span> {{ $order->delivery_date?->format('d/m/Y') ?? 'To be confirmed' }}
            @if ($order->payment_term_name)<br><span class="muted">Payment terms:</span> {{ $order->payment_term_name }}@endif
        </td>
    </tr>
</table>

<table>
    <thead><tr><th>Item</th><th class="r">Qty</th><th>Unit</th><th class="r">Price</th><th class="r">Total</th></tr></thead>
    <tbody>
    @foreach ($order->lines->sortBy(fn ($l) => [$order->destinations->search(fn ($d) => $d->id === $l->destination_id), $l->sort]) as $line)
        @if ($order->destinations->count() > 1 && ($loop->first || $line->destination_id !== $at))
            @php($to = $order->destinations->firstWhere('id', $line->destination_id))
            <tr><td colspan="5" style="background:#f3f4f6"><strong>{{ $to->recipient }}</strong> · {{ $to->oneLine() }}@if ($to->contact())<br><span class="muted">{{ $to->contact() }}</span>@endif</td></tr>
        @endif
        @php($at = $line->destination_id)
        <tr>
            <td>{{ $line->description }}<br><span class="muted">{{ $line->sku }}</span>@if ((float) $line->deal_discount > 0)<br><span class="muted">{{ $line->deal_label }}: −{{ Money::format($line->deal_discount) }}</span>@endif @if ((float) $line->points_discount > 0)<br><span class="muted">−{{ Money::format($line->points_discount) }} with points</span>@endif</td>
            <td class="r">{{ StockLedger::qty($line->quantity) }}</td>
            <td>{{ $line->unit_name }}@if ($line->unit_factor > 1) <span class="muted">× {{ $line->unit_factor }}</span>@endif</td>
            <td class="r">{{ Money::format($line->unit_price) }}</td>
            <td class="r">{{ Money::format($line->total) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    @if ((float) $order->delivery_fee > 0)
        <tr><td class="muted">Goods</td><td class="r">{{ Money::format((float) $order->subtotal - (float) $order->delivery_fee) }}</td></tr>
        <tr><td class="muted">Delivery</td><td class="r">{{ Money::format($order->delivery_fee) }}</td></tr>
    @endif
    <tr><td class="muted">Subtotal</td><td class="r">{{ Money::format($order->subtotal) }}</td></tr>
    @if ($company->gst_registered)<tr><td class="muted">GST</td><td class="r">{{ Money::format($order->gst) }}</td></tr>@endif
    <tr><td><strong>Total</strong></td><td class="r"><strong>{{ Money::format($order->total) }}</strong></td></tr>
</table>

<p class="muted" style="margin-top:8mm;font-size:8.5pt">This is an order confirmation, not a tax invoice. Prices {{ $company->gst_registered ? ($company->prices_include_gst ? 'include' : 'exclude') : 'have no' }} GST{{ $company->gst_registered && ! $company->prices_include_gst ? ' (added above)' : '' }}. A tax invoice is issued when the goods are dispatched.</p>
</body>
</html>
