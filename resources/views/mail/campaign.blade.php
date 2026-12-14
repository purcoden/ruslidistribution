@php
    $body = '<div style="font-size:15px;line-height:1.6;">'.$bodyHtml.'</div>'
        .'<p style="margin:20px 0 0;">Salam,<br><strong>'.e($senderName).'</strong><br>'.e($company->name).'</p>';
    $footer = e($company->legal_name ?: $company->name)
        .($unsubscribeUrl ? '<br>Tidak ingin menerima email ini lagi? <a href="'.e($unsubscribeUrl).'" style="color:#087a30;">Berhenti berlangganan</a>.' : '')
        .($pixelUrl ? '<img src="'.e($pixelUrl).'" width="1" height="1" alt="" style="display:block;border:0;">' : '');
@endphp
@include('mail.layout', ['company' => $company, 'body' => $body, 'footer' => $footer, 'preheader' => $preheader ?? ''])
