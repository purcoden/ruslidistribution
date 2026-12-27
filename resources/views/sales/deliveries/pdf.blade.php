<!DOCTYPE html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<title>Delivery {{ $note->number }}</title>
<style>
    @page { margin: 18mm 15mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #111827; }
    h1 { font-size: 17pt; margin: 0 0 2mm; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-size: 8pt; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 2mm 1.5mm; }
    td { padding: 2.5mm 1.5mm; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
    .r { text-align: right; white-space: nowrap; }
    .half { width: 50%; border: 0; padding: 0; }
    .sign { margin-top: 18mm; }
</style>
</head>
<body>
@php use App\Modules\Inventory\Support\StockLedger; @endphp
<table style="margin-bottom:6mm"><tr>
    <td class="half"><strong style="font-size:12pt">{{ $company->name }}</strong><br>@foreach ($company->addressLines() as $line){{ $line }}<br>@endforeach @if ($company->abn)ABN {{ $company->formattedAbn() }}@endif</td>
    <td class="half" style="text-align:right"><h1>Delivery note</h1><strong>{{ $note->number }}</strong><br><span class="muted">{{ $note->dispatched_at->format('d/m/Y') }} · order {{ $note->order->number }}</span></td>
</tr></table>
<table style="margin-bottom:6mm"><tr>
    <td class="half"><span class="muted">Deliver to</span><br>@if ($to = $note->destination)<strong>{{ $to->recipient }}</strong><br>{{ $to->address_line }}<br>{{ $to->place() }}@if ($to->phone)<br>Phone {{ $to->phone }}@endif @if ($to->email)<br>{{ $to->email }}@endif @if ($to->instructions)<br><span class="muted">{{ $to->instructions }}</span>@endif
        @else<strong>{{ $note->customer?->name ?? 'Walk-in customer' }}</strong><br>{{ $note->delivery_address }}@endif</td>
    <td class="half"><span class="muted">From</span> {{ $note->location->name }}@if ($note->destination && $note->customer && $note->destination->recipient !== $note->customer->name)<br><span class="muted">Ordered by</span> {{ $note->customer->name }}@endif @if ($note->order->customer_reference)<br><span class="muted">Your PO</span> {{ $note->order->customer_reference }}@endif @if ($note->notes)<br><span class="muted">Note</span> {{ $note->notes }}@endif</td>
</tr></table>
<table>
    <thead><tr><th>Item</th><th>SKU</th><th class="r">Quantity</th><th>Unit</th></tr></thead>
    <tbody>
    @foreach ($note->lines as $line)
        <tr><td>{{ $line->description }}</td><td class="muted">{{ $line->sku }}</td><td class="r"><strong>{{ StockLedger::qty($line->quantity) }}</strong></td><td>{{ $line->unit_name }}@if ($line->unit_factor > 1) <span class="muted">× {{ $line->unit_factor }}</span>@endif</td></tr>
    @endforeach
    </tbody>
</table>
<table class="sign"><tr>
    <td class="half" style="border-top:1px solid #9ca3af;padding-top:2mm"><span class="muted">Received by (name and signature)</span></td>
    <td class="half" style="padding-left:10mm"><div style="border-top:1px solid #9ca3af;padding-top:2mm"><span class="muted">Date</span></div></td>
</tr></table>
</body>
</html>
