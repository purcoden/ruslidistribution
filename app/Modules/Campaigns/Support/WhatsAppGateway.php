<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Models\WaNumber;

interface WhatsAppGateway
{
    /**
     * Kirim pesan template (satu-satunya jenis pesan yang boleh dimulai bisnis) dan kembalikan id pesan dari penyedia.
     *
     * @param  list<string>  $params  nilai variabel {{1}}, {{2}}, ... pada body template
     *
     * @throws WhatsAppException
     */
    public function sendTemplate(WaNumber $number, string $toE164, string $template, string $language, array $params): string;

    /**
     * Kirim pesan teks bebas. Hanya diizinkan WhatsApp dalam 24 jam sejak pesan terakhir customer.
     *
     * @throws WhatsAppException
     */
    public function sendText(WaNumber $number, string $toE164, string $body): string;
}
