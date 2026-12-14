<?php

namespace App\Modules\Campaigns\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Support\WhatsAppWebhookHandler;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Webhook WhatsApp Cloud API. Verifikasi awal memakai token, setiap pengiriman wajib bertanda tangan HMAC
 * dengan app secret. Tanpa app secret terkonfigurasi, semua pengiriman ditolak (gagal tertutup).
 */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $expected = (string) config('services.whatsapp.verify_token');

        if ($expected !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($expected, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request, WhatsAppWebhookHandler $handler): Response
    {
        $secret = (string) config('services.whatsapp.app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256');

        if ($secret === '' || ! hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $signature)) {
            return response('Invalid signature', 403);
        }

        $payload = json_decode($request->getContent(), true);

        if (is_array($payload)) {
            $handler->handle($payload);
        }

        // Meta mengulang kirim bila bukan 200; kesalahan data tidak boleh memicu pengulangan tanpa akhir.
        return response('OK', 200);
    }
}
