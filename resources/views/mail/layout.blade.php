<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $company->name }}</title></head>
<body style="margin:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#101828;">
@if (filled($preheader ?? null))<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:#f4f6f8;">{{ $preheader }}</div>@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f8;padding:24px 12px;">
<tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px;overflow:hidden;border:1px solid #e4e7ec;">
        <tr><td style="background:#0a3b1e;padding:16px 24px;">
            @if ($company->logo_path)<img src="{{ asset($company->logo_path) }}" alt="" height="36" style="vertical-align:middle;background:#fff;border-radius:6px;padding:3px;">@endif
            <span style="color:#ffffff;font-size:16px;font-weight:bold;vertical-align:middle;margin-left:8px;">{{ $company->name }}</span>
        </td></tr>
        <tr><td style="padding:24px;font-size:15px;line-height:1.6;">{!! $body !!}</td></tr>
        <tr><td style="padding:16px 24px;background:#f9fafb;border-top:1px solid #e4e7ec;font-size:12px;color:#475467;">
            {!! $footer ?? e($company->legal_name ?: $company->name) !!}
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
