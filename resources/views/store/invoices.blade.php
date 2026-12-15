@extends('store.layout')
@section('title', 'Invoices')
@section('content')
@php use App\Support\Money; @endphp
<h1 class="mb-3 text-xl font-bold">Invoices</h1>
@forelse ($invoices as $i)
    <a href="{{ route('store.invoices.pdf', $i) }}" target="_blank" rel="noopener" class="mb-2 flex min-h-14 items-center justify-between gap-3 rounded-lg border border-line bg-white p-3 hover:bg-canvas">
        <span><span class="font-mono font-semibold">{{ $i->number }}</span><span class="block text-xs text-muted">{{ $i->invoice_date->format('d/m/Y') }} · due {{ $i->due_date->format('d/m/Y') }}</span></span>
        <span class="text-right"><span class="block font-semibold">{{ Money::format($i->total) }}</span><x-status :tone="$i->statusTone()">{{ $i->statusLabel() }}</x-status></span>
    </a>
@empty
    <p class="py-10 text-center text-muted">No invoices yet.</p>
@endforelse
{{ $invoices->links() }}
@endsection
