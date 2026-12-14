<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Sends an old staff address (before the move to /admin-panel) to its new home, keeping the query string
 * so password reset links still carry the email address.
 */
class LegacyRedirectController extends Controller
{
    public function __invoke(Request $request, string $path): RedirectResponse
    {
        $query = $request->getQueryString();

        return redirect('/admin-panel/'.$path.($query ? '?'.$query : ''));
    }
}
