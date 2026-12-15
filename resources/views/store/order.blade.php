@extends('store.layout')
@section('title', $order->number)
@section('content')
@php use App\Support\Money; use App\Modules\Inventory\Support\StockLedger; @endphp
<a href="{{ route('store.orders') }}" class="text-sm text-muted hover:underline">← My orders</a>
<div class="mt-2 flex flex-wrap items-center justify-between gap-2"><h1 class="text-xl font-bold">{{ $order->number }}</h1><x-status :tone="$order->statusTone()">{{ $order->statusLabel() }}</x-status></div>
<p class="text-sm text-muted">{{ $order->order_date->format('d/m/Y') }}@if ($order->delivery_date) · delivery {{ $order->delivery_date->format('d/m/Y') }}@endif @if ($order->delivery_address)<br>{{ $order->delivery_address }}@endif</p>
@if ($order->status === 'pending')<p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">We’re checking this order and will confirm it shortly.</p>@endif
<ul class="mt-3 divide-y divide-line rounded-lg border border-line bg-white">
    @foreach ($order->lines as $l)<li class="flex justify-between gap-3 p-3 text-sm"><span>{{ StockLedger::qty($l->quantity) }} × {{ $l->unit_name }} {{ $l->description }}<span class="block text-xs text-muted">{{ Money::format($l->unit_price) }} each</span></span><span class="font-medium">{{ Money::format($l->total) }}</span></li>@endforeach
    <li class="flex justify-between p-3 font-bold"><span>Total (incl. GST {{ Money::format($order->gst) }})</span><span>{{ Money::format($order->total) }}</span></li>
</ul>
@foreach ($invoices as $i)<a href="{{ route('store.invoices.pdf', $i) }}" target="_blank" rel="noopener" class="mt-3 flex min-h-11 items-center justify-center rounded-lg border border-line bg-white text-sm font-semibold hover:bg-canvas">Tax invoice {{ $i->number }} (PDF)</a>@endforeach
@endsection
