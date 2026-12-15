<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Inventory\Http\Controllers\StockDocumentController;
use App\Modules\Inventory\Support\StockLineInput;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierReturn;
use App\Modules\Purchasing\Support\SupplierReturnService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupplierReturnController extends StockDocumentController
{
    protected string $viewPermission = 'purchasing.view';

    public function index(Request $request): View
    {
        $companies = $this->visibleCompanies($request);
        $filters = $request->validate(['company' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:60']]);
        $term = trim($filters['q'] ?? '');

        return view('purchasing.returns.index', [
            'returns' => $this->scopeToCompanies(SupplierReturn::query(), $companies, $filters['company'] ?? null)
                ->when($term !== '', fn (Builder $q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.addcslashes($term, '%_\\').'%')
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))))
                ->with(['supplier:id,name', 'company:id,name', 'location:id,name'])->withCount('lines')->latest('id')->paginate(25)->withQueryString(),
            'filters' => $filters + ['company' => null, 'q' => null, 'status' => null],
            'companies' => $companies,
            'canCreate' => $request->user()->can('purchasing.update'),
            'canSeeCosts' => fn (int $companyId) => $this->access->can($request->user(), 'products.costs', $companyId),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('purchasing.update'), 403);
        $order = $request->integer('order') ? PurchaseOrder::query()->forCurrentCompany()->find($request->integer('order')) : null;

        return view('purchasing.returns.form', [
            'suppliers' => Supplier::query()->forCurrentCompany()->orderByDesc('active')->orderBy('name')->pluck('name', 'id')->all(),
            'locations' => $this->activeLocations(),
            'reasons' => SupplierReturn::REASONS,
            'order' => $order,
        ]);
    }

    public function store(Request $request, SupplierReturnService $service): RedirectResponse
    {
        abort_unless($request->user()->can('purchasing.update'), 403);
        $companyId = $this->context->id();
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('company_id', $companyId)],
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')],
            'purchase_order_id' => ['nullable', 'integer', Rule::exists('purchase_orders', 'id')->where('company_id', $companyId)],
            'reason' => ['required', Rule::in(array_keys(SupplierReturn::REASONS))],
            'note' => [Rule::requiredIf($request->input('reason') === 'other'), 'nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array'],
        ], ['note.required' => 'Explain the return in the note.', 'lines.required' => 'Add at least one item.']);

        $return = $service->create($this->context->current(), Supplier::query()->findOrFail($data['supplier_id']), $this->location($data['location_id']),
            isset($data['purchase_order_id']) ? PurchaseOrder::query()->find($data['purchase_order_id']) : null,
            $data['reason'], $data['note'] ?? null, StockLineInput::resolve($data['lines'], $companyId), $request->user());

        return to_route('purchasing.returns.show', $return)->with('status', "{$return->number} posted. Stock reduced.");
    }

    public function show(Request $request, SupplierReturn $return): View
    {
        $this->access->authorize($request->user(), 'purchasing.view', $return->company_id);
        $return->load(['lines.variant.product.units', 'lines.batch', 'supplier', 'order', 'location', 'company', 'creator']);

        return view('purchasing.returns.show', [
            'return' => $return,
            'canSeeCosts' => $this->access->can($request->user(), 'products.costs', $return->company_id),
        ]);
    }
}
