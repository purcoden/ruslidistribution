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
        // Responses that deliberately set their own policy are left alone.
        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'DENY');
        }
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // No feature uses the camera, location or microphone yet. Open them per feature when needed.
        $response->headers->set('Permissions-Policy', 'camera=(), geolocation=(), microphone=()');

        // Browsers ignore this header (and log a console warning) on http:// other than localhost.
        if ($request->isSecure() || in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)) {
            $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        }
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        // The backoffice should never show up in search results.
        if ($request->is('admin-panel', 'admin-panel/*')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        // Signed-in pages hold business data: never keep them in the browser or a shared proxy cache,
        // so the Back button after signing out (or the next person on the computer) can't show them.
        if (($request->hasSession() && $request->user() !== null) || $request->routeIs('two-factor.*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        if (config('crm.security.csp') && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->policy());
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /**
     * Every asset is served from our own origin. 'unsafe-eval' is required by Alpine.js (x-data expressions);
     * views have no inline scripts or handlers, and forms may only post to our own origin.
     */
    private function policy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-eval'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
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
