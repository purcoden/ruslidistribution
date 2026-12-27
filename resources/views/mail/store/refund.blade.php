@extends('mail.store.layout')

@section('body')
@php
    use App\Modules\Inventory\Support\StockLedger;
    use App\Support\Money;
    $cell = "font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:14px;line-height:150%;color:#3c3c3c;border:1px solid #e5e5e5;padding:12px;";
@endphp
<p style="margin:0 0 16px;">Hi {{ $name }},</p>
<p style="margin:0 0 24px;">
    @if ($status === 'approved') We’ve approved your refund for order {{ $refund->order->number }}. We’ll pay it once the goods are back with us.
    @elseif ($status === 'declined') We can’t refund this request for order {{ $refund->order->number }}.
    @elseif ($status === 'refunded') Your refund for order {{ $refund->order->number }} is done.
    @else We’ve received your refund request for order {{ $refund->order->number }}. We’ll look at it and email you our answer.
    @endif
</p>
@if ($refund->staff_note)<p style="margin:0 0 24px;border-left:4px solid #e5e5e5;padding-left:14px;">{{ $refund->staff_note }}</p>@endif

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;border:1px solid #e5e5e5;margin:0 0 28px;">
    @if ($status !== 'refunded')
        @foreach ($refund->lines as $line)
            <tr><td style="{{ $cell }}">{{ $line->invoiceLine->description }}</td><td align="right" style="{{ $cell }}">{{ StockLedger::qty($line->quantity) }} {{ $line->invoiceLine->unit_name }}</td></tr>
        @endforeach
    @else
        @if ((float) $refund->paid_back > 0)<tr><th align="left" style="{{ $cell }}">Paid back by {{ mb_strtolower($refund->methodLabel()) }}</th><td align="right" style="{{ $cell }}"><strong>{{ Money::format($refund->paid_back) }}</strong></td></tr>@endif
        @if ((float) $refund->credited - (float) $refund->paid_back > 0.004)<tr><th align="left" style="{{ $cell }}">Taken off what you owe, or kept as credit</th><td align="right" style="{{ $cell }}">{{ Money::format((float) $refund->credited - (float) $refund->paid_back) }}</td></tr>@endif
    @endif
    <tr><th align="left" style="{{ $cell }}">Reason</th><td align="right" style="{{ $cell }}">{{ $refund->reasonLabel() }}</td></tr>
</table>

@if ($orderUrl)<p style="margin:0 0 24px;"><a href="{{ $orderUrl }}" style="display:inline-block;background-color:{{ $look['colour'] }};border-radius:3px;color:#ffffff;font-weight:bold;padding:12px 20px;text-decoration:none;">View your order</a></p>@endif
<p style="margin:0;">Questions? Just reply to this email.</p>
@endsection
