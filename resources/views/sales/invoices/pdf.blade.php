<!DOCTYPE html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<title>{{ $invoice->number }}</title>
<style>
    @page { margin: 18mm 15mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #111827; }
    h1 { font-size: 18pt; margin: 0 0 2mm; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-size: 8pt; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 2mm 1.5mm; }
    td { padding: 2mm 1.5mm; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
    .r { text-align: right; white-space: nowrap; }
    .half { width: 50%; border: 0; padding: 0; vertical-align: top; }
    .totals { width: 62mm; margin-left: auto; margin-top: 4mm; }
    .totals td { border: 0; padding: 1mm 1.5mm; }
</style>
</head>
<body>
@php
    use App\Support\Money; use App\Modules\Inventory\Support\StockLedger;
    $credit = $invoice->isCreditNote();
    $title = $credit ? 'Adjustment note' : ($company->gst_registered ? 'Tax invoice' : 'Invoice');
@endphp
<table style="margin-bottom:6mm"><tr>
    <td class="half"><strong style="font-size:12pt">{{ $company->name }}</strong><br>@foreach ($company->addressLines() as $line){{ $line }}<br>@endforeach @if ($company->abn)ABN {{ $company->formattedAbn() }}<br>@endif {{ $company->phone }} {{ $company->email }}</td>
    <td class="half" style="text-align:right"><h1>{{ $title }}</h1><strong>{{ $invoice->number }}</strong><br><span class="muted">Date {{ $invoice->invoice_date->format('d/m/Y') }}</span>
        @if ($credit && $invoice->original)<br><span class="muted">Against {{ $invoice->original->number }}</span>@endif
        @unless ($credit)<br><span class="muted">Due {{ $invoice->due_date->format('d/m/Y') }}@if ($invoice->payment_term_name) ({{ $invoice->payment_term_name }})@endif</span>@endunless</td>
</tr></table>
<table style="margin-bottom:6mm"><tr>
    <td class="half"><span class="muted">{{ $credit ? 'Credited to' : 'Bill to' }}</span><br><strong>{{ $invoice->customer_name ?? 'Walk-in customer' }}</strong>
        @if ($invoice->customer_abn)<br>ABN {{ $invoice->customer?->formattedAbn() ?? $invoice->customer_abn }}@endif
        @if ($invoice->customer_reference)<br>Your PO {{ $invoice->customer_reference }}@endif</td>
    <td class="half">@if ($invoice->delivery_address)<span class="muted">Delivered to</span><br>{{ $invoice->delivery_address }}@endif</td>
</tr></table>
<table>
    <thead><tr><th>Description</th><th class="r">Qty</th><th>Unit</th><th class="r">Price</th>@if ($company->gst_registered)<th class="r">GST</th>@endif<th class="r">Amount</th></tr></thead>
    <tbody>
    @foreach ($invoice->lines as $line)
        <tr>
            <td>{{ $line->description }}<br><span class="muted">{{ $line->sku }}</span>@if ((float) $line->deal_discount > 0)<br><span class="muted">{{ $line->deal_label }}: −{{ Money::format($line->deal_discount) }}</span>@endif @if ((float) $line->points_discount > 0)<br><span class="muted">−{{ Money::format($line->points_discount) }} with points</span>@endif</td>
            <td class="r">{{ StockLedger::qty($line->quantity) }}</td>
            <td>{{ $line->unit_name }}@if ($line->unit_factor > 1) <span class="muted">× {{ $line->unit_factor }}</span>@endif</td>
            <td class="r">{{ Money::format($line->unit_price) }}</td>
            @if ($company->gst_registered)<td class="r">{{ (float) $line->gst > 0 ? Money::format($line->gst) : 'GST free' }}</td>@endif
            <td class="r">{{ Money::format($line->total) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<table class="totals">
    <tr><td class="muted">Subtotal (ex GST)</td><td class="r">{{ Money::format($invoice->subtotal) }}</td></tr>
    @if ($company->gst_registered)<tr><td class="muted">Total GST</td><td class="r">{{ Money::format($invoice->gst) }}</td></tr>@endif
    <tr><td><strong>Total{{ $credit ? ' credit' : '' }}</strong></td><td class="r"><strong>{{ Money::format($invoice->total) }}</strong></td></tr>
    @unless ($credit)
        @if ((float) $invoice->amount_paid > 0)<tr><td class="muted">Paid</td><td class="r">{{ Money::format($invoice->amount_paid) }}</td></tr>@endif
        @if ((float) $invoice->amount_credited > 0)<tr><td class="muted">Credited</td><td class="r">{{ Money::format($invoice->amount_credited) }}</td></tr>@endif
        <tr><td><strong>Amount owing</strong></td><td class="r"><strong>{{ Money::format(max(0, $invoice->balance())) }}</strong></td></tr>
    @endunless
</table>
@if (! $credit && $invoice->balance() > 0 && $company->bankDetails())
<p style="margin-top:8mm"><strong>How to pay</strong><br>@foreach ($company->bankDetails() as $label => $value)<span class="muted">{{ $label }}</span> {{ $value }}<br>@endforeach<span class="muted">Reference</span> {{ $invoice->number }}</p>
@endif
@if ($invoice->notes)<p class="muted" style="margin-top:6mm">{{ $invoice->notes }}</p>@endif
@if ($company->gst_registered && ! $credit)<p class="muted" style="margin-top:8mm;font-size:8pt">Total GST is included in the amounts above where shown. Please check the layout of this invoice with your accountant.</p>@endif
</body>
</html>
