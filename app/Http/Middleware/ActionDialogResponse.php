<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Action forms are submitted via fetch by the confirm dialog (X-Action-Dialog header). Instead of letting
 * the browser follow the redirect, the outcome is summarised as JSON so the dialog can show success or failure;
 * the target page opens once the user closes the result dialog.
 *
 * The "status" flash is dropped on success (the dialog has already shown it). On failure, flashed errors and
 * old input are kept so the target page shows them next to the fields.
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

        // A signed-in action that bounces to the sign-in page means the session ran out. Guest forms (sign-in,
        // password reset) legitimately go back to the sign-in page, so they are answered normally.
        if (parse_url($target, PHP_URL_PATH) === parse_url(route('login'), PHP_URL_PATH) && ! $request->routeIs('login.store', 'password.*', 'two-factor.*')) {
            return response()->json(['ok' => false, 'message' => 'Your session has expired. Please sign in again to continue.', 'errors' => [], 'redirect' => $target]);
        }

        $ok = $lines === [];
        $message = (string) $session->get($ok ? 'status' : 'error_message', '');
        $title = $session->get($ok ? 'status_title' : 'error_title');

        // The dialog has shown the outcome; the next page must not show it again as an alert.
        $session->forget(['status', 'status_title']);
        $session->flash('alert_shown', true);

        return response()->json(['ok' => $ok, 'title' => $title, 'message' => $message, 'errors' => $lines, 'redirect' => $target]);
    }
}
