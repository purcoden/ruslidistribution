@extends('mail.store.layout')

@section('body')
<p style="margin:0 0 16px;">Hi {{ $name }},</p>
<p style="margin:0 0 24px;">We’ve added {{ count($products) + $more === 1 ? 'a new product' : 'new products' }} to our store:</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;border:1px solid #e5e5e5;margin:0 0 28px;">
    @foreach ($products as $product)
        <tr>
            <td width="80" style="border-bottom:1px solid #e5e5e5;padding:12px 0 12px 12px;vertical-align:middle;">
                @if ($product['image'])<a href="{{ $product['url'] }}"><img src="{{ $product['image'] }}" width="80" height="80" alt="" style="display:block;border:0;width:80px;height:80px;object-fit:cover;background-color:#f7f7f7;"></a>@endif
            </td>
            <td style="border-bottom:1px solid #e5e5e5;padding:12px;vertical-align:middle;font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:14px;line-height:150%;color:#3c3c3c;">
                <a href="{{ $product['url'] }}" style="color:{{ $look['colour'] }};font-weight:bold;text-decoration:underline;">{{ $product['name'] }}</a>
                @if ($product['category'])<br><span style="font-size:12px;color:#6b6b6b;">{{ $product['category'] }}</span>@endif
                @if ($product['price'])<br>{{ $product['price'] }}@endif
            </td>
        </tr>
    @endforeach
</table>

<p style="margin:0 0 24px;"><a href="{{ $shopUrl }}" style="display:inline-block;background-color:{{ $look['colour'] }};border-radius:3px;color:#ffffff;font-weight:bold;padding:12px 20px;text-decoration:none;">{{ $more > 0 ? "See these and {$more} more" : 'Go to the store' }}</a></p>
<p style="margin:0;">See you soon at {{ $company->name }}.</p>
@endsection
