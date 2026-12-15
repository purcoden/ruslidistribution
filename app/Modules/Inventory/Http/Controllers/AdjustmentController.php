<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Support\AdjustmentService;
use App\Modules\Inventory\Support\StockLineInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdjustmentController extends StockDocumentController
{
    public function index(Request $request): View
    {
        $companies = $this->visibleCompanies($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(StockAdjustment::STATUSES))],
            'company' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:40'],
        ]);

        $adjustments = $this->scopeToCompanies(StockAdjustment::query(), $companies, $filters['company'] ?? null)
            ->when($filters['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
            ->when($filters['q'] ?? null, fn (Builder $q, $t) => $q->where('number', 'like', '%'.addcslashes($t, '%_\\').'%'))
            ->with(['location:id,name', 'company:id,name', 'creator:id,name'])->withCount('lines')
            ->latest('id')->paginate(25)->withQueryString();

        return view('stock.adjustments.index', [
            'adjustments' => $adjustments,
            'filters' => $filters + ['status' => null, 'company' => null, 'q' => null],
            'companies' => $companies,
            'canCreate' => $request->user()->can('stock.create'),
            'canSeeCosts' => fn (int $companyId) => $this->access->can($request->user(), 'products.costs', $companyId),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('stock.create'), 403);
        $company = $this->context->current();

        return view('stock.adjustments.form', [
            'locations' => $this->activeLocations(),
            'reasons' => array_intersect_key(StockAdjustment::REASONS, array_flip(StockAdjustment::MANUAL_REASONS)),
            'limit' => (float) $company->adjustment_approval_limit,
            'canApprove' => $request->user()->can('stock.approve'),
        ]);
    }

    public function store(Request $request, AdjustmentService $service): RedirectResponse
    {
        abort_unless($request->user()->can('stock.create'), 403);
        $data = $request->validate([
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')],
            'reason' => ['required', Rule::in(StockAdjustment::MANUAL_REASONS)],
            'note' => [Rule::requiredIf(fn () => in_array($request->input('reason'), ['other', 'error'], true)), 'nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array'],
        ], ['note.required' => 'Explain the adjustment in the note.', 'lines.required' => 'Add at least one item.']);

        $adjustment = $service->create($this->context->current(), $this->location($data['location_id']), $data['reason'], $data['note'] ?? null,
            StockLineInput::resolve($data['lines'], $this->context->id(), signed: true), $request->user());

        return to_route('stock.adjustments.show', $adjustment)->with('status', $adjustment->status === 'posted'
            ? "{$adjustment->number} posted. Stock updated."
            : "{$adjustment->number} is waiting for approval.");
    }

    public function show(Request $request, StockAdjustment $adjustment): View
    {
        $this->access->authorize($request->user(), 'stock.view', $adjustment->company_id);
        $adjustment->load(['lines.variant.product.units', 'lines.batch', 'location', 'company', 'creator', 'decider']);

        return view('stock.adjustments.show', [
            'adjustment' => $adjustment,
            'canApprove' => $adjustment->status === 'pending' && $this->access->can($request->user(), 'stock.approve', $adjustment->company_id),
            'canSeeCosts' => $this->access->can($request->user(), 'products.costs', $adjustment->company_id),
        ]);
    }

    public function approve(Request $request, StockAdjustment $adjustment, AdjustmentService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'stock.approve', $adjustment->company_id);
        $service->approve($adjustment, $request->user());

        return to_route('stock.adjustments.show', $adjustment)->with('status', "{$adjustment->number} approved. Stock updated.");
    }

    public function reject(Request $request, StockAdjustment $adjustment, AdjustmentService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'stock.approve', $adjustment->company_id);
        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:255']]);
        $service->reject($adjustment, $request->user(), $data['decision_note'] ?? null);

        return to_route('stock.adjustments.show', $adjustment)->with('status', "{$adjustment->number} rejected.");
    }
}
