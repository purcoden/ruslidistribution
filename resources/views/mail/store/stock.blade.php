@extends('mail.store.layout')

@section('body')
@php use App\Modules\Inventory\Support\StockLedger; $cell = "font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:14px;line-height:150%;color:#3c3c3c;border:1px solid #e5e5e5;padding:12px;"; @endphp
<p style="margin:0 0 24px;">Stock at {{ $company->name }} went past its limits:</p>
@foreach ($groups as $title => $items)
    <h2 style="margin:0 0 12px;font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:18px;font-weight:bold;line-height:130%;color:{{ $look['colour'] }};">{{ $title }}</h2>
    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;border:1px solid #e5e5e5;margin:0 0 28px;">
        <thead><tr><th align="left" style="{{ $cell }}">Product</th><th align="right" style="{{ $cell }}">On hand</th><th align="right" style="{{ $cell }}">Min / max</th></tr></thead>
        <tbody>
        @foreach ($items->take(50) as $item)
            <tr><td style="{{ $cell }}"><a href="{{ route('stock.card', $item->variant_id) }}" style="color:{{ $look['colour'] }};text-decoration:underline;">{{ $item->name }}</a><br><span style="font-size:12px;color:#6b6b6b;">{{ $item->sku }} · {{ $item->location }}</span></td>
                <td align="right" style="{{ $cell }}white-space:nowrap;"><strong>{{ StockLedger::qty($item->on_hand) }}</strong> {{ $item->unit }}</td>
                <td align="right" style="{{ $cell }}white-space:nowrap;">{{ $item->min !== null ? StockLedger::qty($item->min) : '—' }} / {{ $item->max !== null ? StockLedger::qty($item->max) : '—' }}</td></tr>
        @endforeach
        @if ($items->count() > 50)<tr><td colspan="3" style="{{ $cell }}">and {{ $items->count() - 50 }} more</td></tr>@endif
        </tbody>
    </table>
@endforeach
<p style="margin:0;">@if ($toOrder)<a href="{{ route('purchasing.suggestions.index') }}" style="color:{{ $look['colour'] }};text-decoration:underline;">See what to order</a> · @endif<a href="{{ route('stock.limits') }}" style="color:{{ $look['colour'] }};text-decoration:underline;">Change the limits</a></p>
@endsection
