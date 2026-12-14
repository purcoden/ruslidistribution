<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Respons yang sengaja memasang kebijakan sendiri (pratinjau email, pratinjau dokumen) tidak ditimpa.
        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'DENY');
        }
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Kamera dan lokasi dipakai untuk check-in kunjungan (Fase 2).
        $response->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');

        // Browser mengabaikan header ini (dan mencatat peringatan di konsol) pada http:// selain localhost.
        if ($request->isSecure() || in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)) {
            $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        }
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        if (config('crm.security.csp') && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->policy());
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /**
     * Semua aset dilayani dari origin sendiri. 'unsafe-eval' diperlukan Alpine.js (ekspresi x-data);
     * tidak ada skrip atau handler inline di tampilan, dan form hanya boleh dikirim ke origin sendiri.
     */
    private function policy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-eval'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https://*.tile.openstreetmap.org",
            "font-src 'self' data:",
            "connect-src 'self'",
            "media-src 'self' blob:",
            "worker-src 'self'",
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
