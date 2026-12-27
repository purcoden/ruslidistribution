@php
    // Email apps ignore most stylesheets: every style is written on the element.
    $text = "font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:14px;line-height:150%;color:#3c3c3c;";
    // Every email says who sent it and how to reach them; the group's details stand in for ones the company hasn't filled in.
    $contact = [
        'address' => implode(', ', $company->addressLines()) ?: config('group.contact.address'),
        'phone' => $company->phone ?: config('group.contact.phone'), 'email' => $company->email ?: config('group.contact.email'),
    ];
@endphp
<!DOCTYPE html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $heading }}</title>
    <style>@media (max-width:480px){.mail-body{padding:28px 20px 24px!important}.mail-head{padding:26px 20px!important}.mail-head h1{font-size:24px!important}.mail-half{display:block!important;width:100%!important;padding:0 0 16px!important}}</style>
</head>
<body style="margin:0;padding:0;background-color:#f7f7f7;-webkit-text-size-adjust:none;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f7f7f7;">
    <tr><td align="center" style="padding:36px 12px 48px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;">
            <tr><td align="center" style="padding:0 0 24px;">
                @if ($look['logo'])
                    <a href="{{ $shopUrl }}" style="text-decoration:none;"><img src="{{ $message->embed(public_path('images/mail/'.$look['logo'])) }}" width="{{ $look['width'] }}" height="60" alt="{{ $company->name }}" style="display:block;border:0;height:60px;width:{{ $look['width'] }}px;font:bold 20px Helvetica,Arial,sans-serif;color:#3c3c3c;"></a>
                @else
                    <strong style="{{ $text }}font-size:20px;">{{ $company->name }}</strong>
                @endif
            </td></tr>
            <tr><td style="background-color:#ffffff;border:1px solid #dedede;border-radius:3px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                    <tr><td class="mail-head" style="background-color:{{ $look['colour'] }};border-radius:2px 2px 0 0;padding:32px 48px;">
                        <h1 style="margin:0;font-family:'Helvetica Neue',Helvetica,Roboto,Arial,sans-serif;font-size:28px;font-weight:300;line-height:140%;color:#ffffff;">{{ $heading }}</h1>
                    </td></tr>
                    <tr><td class="mail-body" style="{{ $text }}padding:44px 48px 32px;">@yield('body')</td></tr>
                </table>
            </td></tr>
            <tr><td align="center" style="{{ $text }}font-size:12px;color:#6b6b6b;padding:24px 24px 0;text-align:center;">
                <strong>{{ $company->name }}</strong>@if ($company->abn) · ABN {{ $company->formattedAbn() }}@endif
                @if ($contact['address'])<br>{{ $contact['address'] }}@endif
                @if ($contact['phone'] || $contact['email'])<br>{{ implode(' · ', array_filter([$contact['phone'], $contact['email']])) }}@endif
                @if ($unsubscribeUrl)<br><br>You get this because you have an account with us. <a href="{{ $unsubscribeUrl }}" style="color:#6b6b6b;text-decoration:underline;">Unsubscribe</a>@endif
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
