<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Inventory\Http\Controllers\StockDocumentController;
use App\Modules\Purchasing\Models\LandedCost;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Support\LandedCostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Intl\Currencies;

class LandedCostController extends StockDocumentController
{
    protected string $viewPermission = 'purchasing.view';

    public function create(Request $request, PurchaseOrder $order): View
    {
        $order->abortUnlessInCurrentCompany();
        abort_unless($request->user()->can('purchasing.update'), 403);
        $order->load(['receipts.lines.variant.product', 'supplier']);
        abort_if($order->receipts->isEmpty(), 403);

        return view('purchasing.costs.form', ['order' => $order]);
    }

    public function store(Request $request, PurchaseOrder $order, LandedCostService $service): RedirectResponse
    {
        $order->abortUnlessInCurrentCompany();
        abort_unless($request->user()->can('purchasing.update'), 403);
        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(LandedCost::METHODS))],
            'charges' => ['required', 'array', 'min:1', 'max:20'],
            'charges.*.type' => ['required', Rule::in(array_keys(LandedCost::TYPES))],
            'charges.*.description' => ['nullable', 'string', 'max:120'],
            'charges.*.currency' => ['required', 'string', 'size:3', Rule::in(Currencies::getCurrencyCodes())],
            'charges.*.exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'charges.*.amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'import_gst' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], ['charges.required' => 'Add at least one cost.', 'charges.*.amount.gt' => 'Enter an amount above 0.']);

        $charges = [];
        foreach (array_values($data['charges']) as $i => $c) {
            if ($c['currency'] !== 'AUD' && empty($c['exchange_rate'])) {
                throw ValidationException::withMessages(["charges.{$i}.exchange_rate" => "Enter the exchange rate for the {$c['currency']} cost (1 AUD = ? {$c['currency']})."]);
            }
            $charges[] = ['type' => $c['type'], 'description' => $c['description'] ?? null, 'currency' => $c['currency'], 'exchange_rate' => (float) ($c['exchange_rate'] ?? 1), 'amount' => (float) $c['amount']];
        }

        $cost = $service->post($order, $data['method'], $charges, (float) ($data['import_gst'] ?? 0), $data['note'] ?? null, $request->user());

        return to_route('purchasing.costs.show', $cost)->with('status', "{$cost->number} added. Average costs updated.");
    }

    public function show(Request $request, LandedCost $cost): View
    {
        $this->access->authorize($request->user(), 'purchasing.view', $cost->company_id);
        $cost->load(['lines', 'allocations.variant.product', 'allocations.receiptLine.receipt', 'order.supplier', 'creator']);

        return view('purchasing.costs.show', ['cost' => $cost]);
    }
}
