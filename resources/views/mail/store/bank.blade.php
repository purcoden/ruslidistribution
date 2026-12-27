{{-- Where to send the money. $reference is what the customer writes with the transfer. --}}
@if ($bank)
    <h2 style="margin:0 0 12px;font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:18px;font-weight:bold;line-height:130%;color:{{ $look['colour'] }};">Our bank details</h2>
    <p style="margin:0 0 28px;">
        @foreach ($bank as $label => $value){{ $label }}: <strong>{{ $value }}</strong><br>
        @endforeach
        Reference: <strong>{{ $reference }}</strong>
    </p>
@else
    <p style="margin:0 0 28px;">Please contact us for our payment details, and quote <strong>{{ $reference }}</strong> with your payment.</p>
@endif
