@php
    $body = collect(preg_split('/\R{2,}/', trim($messageText)))
        ->map(fn ($p) => '<p style="margin:0 0 14px;">'.nl2br(e(trim($p))).'</p>')->implode('')
        .'<p style="margin:18px 0 0;">Hormat kami,<br><strong>'.e($senderName).'</strong><br>'.e($company->name).'</p>'
        .'<p style="margin:18px 0 0;font-size:13px;color:#475467;">Dokumen penawaran terlampir dalam format PDF.</p>';
@endphp
@include('mail.layout', ['company' => $company, 'body' => $body])
