<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Location;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Support\PurchaseSuggestions;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SuggestionController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function index(Request $request, PurchaseSuggestions $suggestions): View
    {
        abort_unless($request->user()->can('purchasing.view'), 403);
        $companyId = $this->context->id();
        $items = $suggestions->for($companyId);

        return view('purchasing.suggestions.index', [
            'groups' => $items->groupBy(fn ($s) => ($s->supplier_id ?? 0).':'.$s->location_id)->sortKeys(),
            'suppliers' => Supplier::query()->forCurrentCompany()->whereIn('id', $items->pluck('supplier_id')->filter())->get()->keyBy('id'),
            'allSuppliers' => Supplier::query()->forCurrentCompany()->where('active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'locations' => Location::query()->whereIn('id', $items->pluck('location_id'))->pluck('name', 'id'),
            'canCreate' => $request->user()->can('purchasing.create'),
        ]);
    }

    public function store(Request $request, PurchaseSuggestions $suggestions): RedirectResponse
    {
        abort_unless($request->user()->can('purchasing.create'), 403);
        $companyId = $this->context->id();
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('company_id', $companyId)->where('active', true)],
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')],
            'variants' => ['required', 'array', 'min:1', 'max:300'],
            'variants.*' => ['integer'],
        ], ['supplier_id.required' => 'Choose the supplier to order from.', 'variants.required' => 'Choose at least one item.']);

        $order = $suggestions->createOrder($this->context->current(), Supplier::query()->findOrFail($data['supplier_id']),
            Location::query()->findOrFail($data['location_id']), array_map('intval', $data['variants']), $request->user());

        return to_route('purchasing.orders.edit', $order)->with('status', "{$order->number} drafted. Check quantities and prices, then submit.");
    }
}
