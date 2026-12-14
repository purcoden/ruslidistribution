<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Formulir aksi dikirim lewat fetch oleh dialog konfirmasi (header X-Action-Dialog). Alih-alih membiarkan
 * browser mengikuti redirect, hasilnya diringkas jadi JSON agar dialog bisa menampilkan berhasil/gagal;
 * halaman tujuan baru dibuka setelah pengguna menutup dialog hasil.
 *
 * Flash "status" dibuang pada keberhasilan (sudah diumumkan dialog). Pada kegagalan, flash error dan
 * input lama dibiarkan agar halaman tujuan menampilkan galat di samping isian.
 */
class ActionDialogResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->headers->has('X-Action-Dialog') || ! $response instanceof RedirectResponse) {
            return $response;
        }

        $session = $request->session();
        $bag = $session->get('errors');
        $lines = $bag instanceof ViewErrorBag ? array_values(array_unique($bag->getBag('default')->all())) : [];
        $target = $response->getTargetUrl();

        if (parse_url($target, PHP_URL_PATH) === '/login') {
            return response()->json(['ok' => false, 'message' => 'Sesi Anda berakhir. Masuk kembali untuk melanjutkan.', 'errors' => [], 'redirect' => $target]);
        }

        $ok = $lines === [];
        $message = (string) $session->get('status', '');

        if ($ok) {
            $session->forget('status');
        }

        return response()->json(['ok' => $ok, 'message' => $message, 'errors' => $lines, 'redirect' => $target]);
    }
}
