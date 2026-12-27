@extends('mail.store.layout')

@section('body')
@php $cell = "font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:14px;line-height:150%;color:#3c3c3c;border:1px solid #e5e5e5;padding:12px;"; @endphp
<p style="margin:0 0 16px;">Hi {{ $name }},</p>
<p style="margin:0 0 24px;">Thank you for buying from us. Your account has moved up to <strong>{{ $level }}</strong>.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;border:1px solid #e5e5e5;margin:0 0 28px;">
    <tr><th align="left" style="{{ $cell }}">Your price level</th><td align="right" style="{{ $cell }}">{{ $level }}</td></tr>
    @if ($discount)<tr><th align="left" style="{{ $cell }}">Your discount</th><td align="right" style="{{ $cell }}">{{ $discount }} off base prices</td></tr>@endif
    @if ($items)<tr><th align="left" style="{{ $cell }}">Products with their own price</th><td align="right" style="{{ $cell }}">{{ $items }}</td></tr>@endif
</table>

<p style="margin:0 0 24px;">Your prices apply to new orders from now on. Sign in to see them. Orders you’ve already placed don’t change.</p>
@if ($shopUrl)<p style="margin:0 0 24px;"><a href="{{ $shopUrl }}" style="display:inline-block;background-color:{{ $look['colour'] }};border-radius:3px;color:#ffffff;font-weight:bold;padding:12px 20px;text-decoration:none;">See your prices</a></p>@endif
<p style="margin:0;">Questions? Just reply to this email.</p>
@endsection
