@extends('store.layout')
@section('title', 'My orders')
@section('content')
@php use App\Support\Money; @endphp
<h1 class="mb-3 text-xl font-bold">My orders</h1>
@forelse ($orders as $o)
    <a href="{{ route('store.orders.show', $o) }}" class="mb-2 flex min-h-14 items-center justify-between gap-3 rounded-lg border border-line bg-white p-3 hover:bg-canvas">
        <span><span class="font-mono font-semibold">{{ $o->number }}</span><span class="block text-xs text-muted">{{ $o->order_date->format('d/m/Y') }}</span></span>
        <span class="text-right"><span class="block font-semibold">{{ Money::format($o->total) }}</span><x-status :tone="$o->statusTone()">{{ $o->statusLabel() }}</x-status></span>
    </a>
@empty
    <p class="py-10 text-center text-muted">No orders yet.</p>
@endforelse
{{ $orders->links() }}
@endsection
