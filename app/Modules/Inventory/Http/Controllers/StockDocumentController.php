<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Location;
use App\Support\CompanyAccess;
use App\Support\CompanyContext;
use Illuminate\Http\Request;

/**
 * Stock and purchasing documents of the active company.
 */
abstract class StockDocumentController extends Controller
{
    /** Needed to open the list. */
    protected string $viewPermission = 'stock.view';

    public function __construct(protected readonly CompanyContext $context, protected readonly CompanyAccess $access) {}

    protected function authorizeList(Request $request): void
    {
        abort_unless($request->user()->can($this->viewPermission), 403);
    }

    /**
     * @return array<int, string>
     */
    protected function activeLocations(): array
    {
        return Location::options($this->context->id());
    }

    protected function location(int $id): Location
    {
        return Location::query()->findOrFail($id);
    }
}
