@extends('mail.store.layout')

@section('body')
@php use App\Support\Money; $h2 = "margin:0 0 18px;font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:18px;font-weight:bold;line-height:130%;color:{$look['colour']};"; @endphp
<p style="margin:0 0 16px;">Hi {{ $name }},</p>
@if ($order->status === 'pending')
    <p style="margin:0 0 28px;">We’ve received your order. We check it first and contact you if anything needs changing.</p>
@else
    <p style="margin:0 0 28px;">We’ve received your order and are getting it ready. Here is what you ordered:</p>
@endif

@if ($toPay > 0)
    <p style="margin:0 0 20px;">Amount to pay: <strong>{{ Money::format($toPay) }}</strong>.{{ $order->pay_first ? ' We send your order once your payment has arrived.' : '' }}</p>
    @if ($payOptions)
        <p style="margin:0 0 28px;">@foreach ($payOptions as $option)<a href="{{ $option['url'] }}" style="display:inline-block;margin:0 8px 8px 0;padding:12px 20px;border-radius:6px;font-weight:bold;text-decoration:none;{{ $loop->first ? "background:{$look['colour']};color:#ffffff;" : "border:1px solid {$look['colour']};color:{$look['colour']};" }}">{{ $option['label'] }}</a>@endforeach</p>
        @if ($order->payment_method === 'wise')<p style="margin:0 0 28px;">Write <strong>{{ $order->number }}</strong> as the reference when you pay with Wise.</p>@endif
    @else
        @include('mail.store.bank', ['reference' => $order->number])
    @endif
@endif

<h2 style="{{ $h2 }}">[Order {{ $order->number }}] ({{ $order->order_date->format('j F Y') }})</h2>
@include('mail.store.lines', ['extra' => array_filter([['Payment method', $payment ?: 'As agreed'], $order->customer_reference ? ['Your reference', $order->customer_reference] : null, $order->delivery_date ? ['Requested for', $order->delivery_date->format('j F Y')] : null])])

@if ($order->delivery_method === 'pickup')
    <h2 style="{{ $h2 }}">Pick up</h2>
    <p style="margin:0 0 28px;">We’ll let you know when your order is ready to collect.</p>
@elseif ($order->destinations->isNotEmpty())
    <h2 style="{{ $h2 }}">{{ $order->destinations->count() > 1 ? 'Delivery addresses' : 'Delivery address' }}</h2>
    @foreach ($order->destinations as $to)
        <p style="margin:0 0 12px;border:1px solid #e5e5e5;padding:12px;font-style:italic;">{{ $to->recipient }}<br>{{ $to->address_line }}<br>{{ $to->place() }}@if ($to->contact())<br>{{ $to->contact() }}@endif @if ($order->destinations->count() > 1)<br><span style="font-style:normal;color:#6b6b6b;">{{ $order->lines->where('destination_id', $to->id)->map(fn ($l) => \App\Modules\Inventory\Support\StockLedger::qty($l->quantity).' × '.$l->description)->implode(', ') }}</span>@endif</p>
    @endforeach
    <p style="margin:0 0 16px;"></p>
@endif

@if ($ordersUrl)<p style="margin:0 0 16px;"><a href="{{ $ordersUrl }}" style="color:{{ $look['colour'] }};text-decoration:underline;">See your orders</a></p>@endif
<p style="margin:0;">Thanks for shopping with {{ $company->name }}.</p>
@endsection
