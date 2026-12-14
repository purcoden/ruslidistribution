<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Models\WaNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business Cloud API (Meta). Token sistem dibaca dari konfigurasi, tidak disimpan di database.
 */
final class CloudApiGateway implements WhatsAppGateway
{
    public function sendTemplate(WaNumber $number, string $toE164, string $template, string $language, array $params): string
    {
        return $this->post($number, [
            'messaging_product' => 'whatsapp',
            'to' => $toE164,
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $language],
                'components' => $params === [] ? [] : [[
                    'type' => 'body',
                    'parameters' => array_map(fn (string $p) => ['type' => 'text', 'text' => $p], $params),
                ]],
            ],
        ]);
    }

    public function sendText(WaNumber $number, string $toE164, string $body): string
    {
        return $this->post($number, [
            'messaging_product' => 'whatsapp',
            'to' => $toE164,
            'type' => 'text',
            'text' => ['body' => $body, 'preview_url' => false],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function post(WaNumber $number, array $payload): string
    {
        $token = config('services.whatsapp.token');

        if (blank($token)) {
            throw new WhatsAppException('WHATSAPP_TOKEN belum diisi.');
        }

        $url = sprintf('https://graph.facebook.com/%s/%s/messages', config('services.whatsapp.graph_version'), $number->phone_number_id);

        try {
            $response = Http::withToken($token)->acceptJson()->timeout(15)->post($url, $payload);
        } catch (ConnectionException) {
            throw new WhatsAppException('Tidak bisa terhubung ke WhatsApp Cloud API.');
        }

        if ($response->failed()) {
            throw new WhatsAppException('WhatsApp menolak pesan: '.($response->json('error.message') ?? 'HTTP '.$response->status()));
        }

        $id = $response->json('messages.0.id');

        if (! is_string($id) || $id === '') {
            throw new WhatsAppException('Respons WhatsApp tidak berisi id pesan.');
        }

        return $id;
    }
}
