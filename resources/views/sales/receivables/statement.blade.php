<!DOCTYPE html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<title>Statement {{ $profile->code }}</title>
<style>
    @page { margin: 18mm 15mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #111827; }
    h1 { font-size: 18pt; margin: 0 0 2mm; } h2 { font-size: 11pt; margin: 7mm 0 2mm; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-size: 8pt; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 2mm 1.5mm; }
    td { padding: 2mm 1.5mm; border-bottom: 1px solid #e5e7eb; }
    .r { text-align: right; white-space: nowrap; }
    .half { width: 50%; border: 0; padding: 0; vertical-align: top; }
</style>
</head>
<body>
@php use App\Support\Money; use App\Modules\Sales\Models\Payment; @endphp
<table style="margin-bottom:6mm"><tr>
    <td class="half"><strong style="font-size:12pt">{{ $company->name }}</strong><br>@foreach ($company->addressLines() as $line){{ $line }}<br>@endforeach @if ($company->abn)ABN {{ $company->formattedAbn() }}@endif</td>
    <td class="half" style="text-align:right"><h1>Statement</h1><span class="muted">{{ today()->format('d/m/Y') }}</span></td>
</tr></table>
<p><span class="muted">Customer</span><br><strong>{{ $customer->name }}</strong> ({{ $profile->code }})@if ($customer->abn)<br>ABN {{ $customer->formattedAbn() }}@endif</p>

<h2>Open invoices</h2>
<table>
    <thead><tr><th>Invoice</th><th>Date</th><th>Due</th><th class="r">Total</th><th class="r">Owing</th></tr></thead>
    <tbody>
    @forelse ($open as $i)
        <tr><td>{{ $i->number }}</td><td>{{ $i->invoice_date->format('d/m/Y') }}</td><td>{{ $i->due_date->format('d/m/Y') }}{!! $i->isOverdue() ? ' <strong>overdue</strong>' : '' !!}</td><td class="r">{{ Money::format($i->total) }}</td><td class="r">{{ Money::format($i->balance()) }}</td></tr>
    @empty
        <tr><td colspan="5" class="muted">No open invoices.</td></tr>
    @endforelse
    </tbody>
</table>

@if ($payments->isNotEmpty())
    <h2>Payments in the last 90 days</h2>
    <table>
        <thead><tr><th>Receipt</th><th>Date</th><th>Method</th><th class="r">Amount</th></tr></thead>
        <tbody>@foreach ($payments as $p)<tr><td>{{ $p->number }}</td><td>{{ $p->paid_on->format('d/m/Y') }}</td><td>{{ Payment::METHODS[$p->method] }}</td><td class="r">{{ Money::format($p->amount) }}</td></tr>@endforeach</tbody>
    </table>
@endif

<p style="margin-top:7mm;font-size:11pt"><strong>Amount owing: {{ Money::format($owed) }}</strong>@if ($credit > 0)<span class="muted"> (after {{ Money::format($credit) }} credit on account)</span>@endif</p>
</body>
</html>
