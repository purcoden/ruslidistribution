@extends('mail.store.layout')

@section('body')
@php use App\Support\Money; $h2 = "margin:0 0 18px;font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:18px;font-weight:bold;line-height:130%;color:{$look['colour']};"; @endphp
<p style="margin:0 0 16px;">Hi {{ $name }},</p>
<p style="margin:0 0 20px;">Here is invoice {{ $invoice->number }}{{ $invoice->order ? " for order {$invoice->order->number}" : '' }}. The PDF is attached.</p>

@if ($balance > 0)
    <p style="margin:0 0 20px;">Amount to pay: <strong>{{ Money::format($balance) }}</strong>{{ $cash ? ', in cash when your order arrives.' : ', due '.($invoice->due_date->isToday() ? 'today' : 'by '.$invoice->due_date->format('j F Y')).'.' }}</p>
    @unless ($cash) @include('mail.store.bank', ['reference' => $invoice->number]) @endunless
@endif

<h2 style="{{ $h2 }}">[Invoice {{ $invoice->number }}] ({{ $invoice->invoice_date->format('j F Y') }})</h2>
@include('mail.store.lines', ['extra' => array_filter([(float) $invoice->amount_paid > 0 ? ['Paid', '−'.Money::format($invoice->amount_paid)] : null, (float) $invoice->amount_credited > 0 ? ['Credited', '−'.Money::format($invoice->amount_credited)] : null, ['Amount owing', Money::format($balance)]])])

@if ($invoice->delivery_address)
    <h2 style="{{ $h2 }}">Delivered to</h2>
    <p style="margin:0 0 28px;border:1px solid #e5e5e5;padding:12px;font-style:italic;">{{ $invoice->delivery_address }}</p>
@endif
<p style="margin:0;">Thanks for shopping with {{ $company->name }}.</p>
@endsection
