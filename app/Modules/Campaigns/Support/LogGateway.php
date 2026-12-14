<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Models\WaNumber;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pengganti untuk lokal/uji: hanya mencatat ke log, tidak mengirim apa pun.
 */
final class LogGateway implements WhatsAppGateway
{
    public function sendTemplate(WaNumber $number, string $toE164, string $template, string $language, array $params): string
    {
        $id = 'log.'.Str::uuid();

        Log::info('WhatsApp (log driver)', ['id' => $id, 'from' => $number->display_phone, 'to' => $toE164, 'template' => $template, 'language' => $language, 'params' => $params]);

        return $id;
    }

    public function sendText(WaNumber $number, string $toE164, string $body): string
    {
        $id = 'log.'.Str::uuid();

        Log::info('WhatsApp text (log driver)', ['id' => $id, 'from' => $number->display_phone, 'to' => $toE164, 'length' => mb_strlen($body)]);

        return $id;
    }
}
