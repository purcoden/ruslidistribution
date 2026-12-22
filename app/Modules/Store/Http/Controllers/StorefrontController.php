<?php

namespace App\Modules\Store\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Serves the React web store. Everything it shows comes from the store API.
 */
class StorefrontController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function __invoke(): Response
    {
        return response()->view('store.app', ['company' => $this->context->current()])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Staff come here from the panel; once signed in they land on the cashier screen. */
    public function staff(): RedirectResponse
    {
        return redirect()->to(route('store.app').'#pos');
    }
}
