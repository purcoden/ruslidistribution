<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Location;
use App\Modules\Organization\Models\Company;
use App\Support\CompanyAccess;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Lists of stock documents cover every company the user may see; new documents belong to the active company.
 */
abstract class StockDocumentController extends Controller
{
    /** Lists show the companies where the user holds this permission. */
    protected string $viewPermission = 'stock.view';

    public function __construct(protected readonly CompanyContext $context, protected readonly CompanyAccess $access) {}

    /**
     * @return Collection<int, Company>
     */
    protected function visibleCompanies(Request $request): Collection
    {
        $companies = $this->access->companiesWith($request->user(), $this->viewPermission);
        abort_if($companies->isEmpty(), 403);

        return $companies;
    }

    protected function scopeToCompanies(Builder $query, Collection $companies, ?int $company): Builder
    {
        return $query->whereIn('company_id', $company && $companies->contains('id', $company) ? [$company] : $companies->pluck('id'));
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
