@extends('mail.store.layout')

@section('body')
@php use App\Support\Money; $cell = "font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:14px;line-height:150%;color:#3c3c3c;border:1px solid #e5e5e5;padding:12px;"; $one = $invoices->count() === 1; @endphp
<p style="margin:0 0 16px;">Hi {{ $name }},</p>
@if ($overdue)
    <p style="margin:0 0 24px;">Our records show we haven’t received your payment yet. If you paid in the last few days, please ignore this email.</p>
@else
    <p style="margin:0 0 24px;">A friendly reminder that payment is due soon.</p>
@endif

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;border:1px solid #e5e5e5;margin:0 0 28px;">
    <thead><tr><th align="left" style="{{ $cell }}">Invoice</th><th align="left" style="{{ $cell }}">Due</th><th align="right" style="{{ $cell }}">Owing</th></tr></thead>
    <tbody>
    @foreach ($invoices as $invoice)
        <tr><td style="{{ $cell }}">{{ $invoice->number }}</td>
            <td style="{{ $cell }}">{{ $invoice->due_date->format('j F Y') }}@if ($invoice->isOverdue())<br><span style="font-size:12px;color:#b32d2e;">{{ (int) $invoice->due_date->diffInDays(today()) }} {{ str('day')->plural((int) $invoice->due_date->diffInDays(today())) }} overdue</span>@endif</td>
            <td align="right" style="{{ $cell }}white-space:nowrap;">{{ Money::format($invoice->balance()) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><th colspan="2" align="left" style="{{ $cell }}border-top-width:4px;">Total to pay:</th><td align="right" style="{{ $cell }}border-top-width:4px;font-weight:bold;">{{ $owing }}</td></tr></tfoot>
</table>

@include('mail.store.bank', ['reference' => $invoices->pluck('number')->implode(', ')])
<p style="margin:0;">The {{ $one ? 'invoice is' : 'invoices are' }} attached. Questions about {{ $one ? 'it' : 'them' }}? Just reply to this email.</p>
@endsection
