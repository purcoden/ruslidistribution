<?php

namespace App\Modules\Store\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\CompanyContext;
use Illuminate\Http\Response;

/**
 * Serves the ANA Furniture shop (resources/furniture). Everything it shows comes from the store API.
 */
class FurnitureStoreController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function __invoke(): Response
    {
        return response()->view('furniture.app', ['company' => $this->context->current()])
            ->header('Cache-Control', 'no-store, private');
    }
}
