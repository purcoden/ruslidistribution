<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Location;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\RefundRequest;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Refunds;
use App\Support\CompanyContext;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RefundController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly Refunds $refunds) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('invoices.view'), 403);
        $filters = $request->validate(['status' => ['nullable', Rule::in(array_keys(RefundRequest::STATUSES))], 'q' => ['nullable', 'string', 'max:60']]);
        $like = '%'.addcslashes(trim($filters['q'] ?? ''), '%_\\').'%';

        return view('sales.refunds.index', [
            'refunds' => RefundRequest::query()->forCurrentCompany()->with(['customer', 'order'])
                ->when($filters['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
                ->when($like !== '%%', fn (Builder $q) => $q->where(fn ($q) => $q->where('number', 'like', $like)->orWhereRelation('customer', 'name', 'like', $like)->orWhereRelation('order', 'number', 'like', $like)))
                // What needs an answer first.
                ->orderByRaw("case status when 'requested' then 0 when 'approved' then 1 else 2 end")->latest('id')->paginate(25)->withQueryString(),
            'filters' => $filters + ['status' => null, 'q' => null], 'statuses' => RefundRequest::STATUSES,
        ]);
    }

    /** Staff enter a refund for a customer: by phone, at the counter, or for a guest. */
    public function create(Request $request, SalesOrder $order): View
    {
        abort_unless($request->user()->can('invoices.create'), 403);

        return view('sales.refunds.create', ['order' => $order->abortUnlessInCurrentCompany()->load('customer'), 'goods' => Refunds::goods($order), 'reasons' => RefundRequest::REASONS]);
    }

    public function store(Request $request, SalesOrder $order): RedirectResponse
    {
        abort_unless($request->user()->can('invoices.create'), 403);
        $order->abortUnlessInCurrentCompany();
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(RefundRequest::REASONS))], 'details' => ['nullable', 'required_if:reason,'.RefundRequest::OTHER, 'string', 'max:1000'],
            'quantities' => ['required', 'array'], 'quantities.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
        ], ['details.required_if' => 'Write down the reason.']);
        $refund = $this->refunds->ask($this->context->current(), $order, $data['quantities'], $data['reason'], $data['details'] ?? null, staff: $request->user());

        return to_route('sales.refunds.show', $refund)->with('status', "{$refund->number} is saved. Pay it when the goods are back, or straight away.");
    }

    public function show(Request $request, RefundRequest $refund): View
    {
        abort_unless($request->user()->can('invoices.view'), 403);
        $refund->abortUnlessInCurrentCompany()->load(['lines.invoiceLine', 'order.lines', 'customer', 'creator', 'decider', 'creditNotes']);
        $asked = $refund->lines->pluck('quantity', 'invoice_line_id');
        // Everything invoiced for the order: staff may refund more or less than asked, and the delivery fee.
        $invoices = Invoice::query()->where('sales_order_id', $refund->sales_order_id)->where('type', 'invoice')->with('lines')->orderBy('id')->get();
        $lines = $invoices->flatMap(fn (Invoice $i) => $i->lines->sortBy('sort'));
        $credited = InvoiceLine::query()->whereIn('source_line_id', $lines->pluck('id'))->groupBy('source_line_id')->selectRaw('source_line_id, sum(quantity) as qty')->pluck('qty', 'source_line_id');

        return view('sales.refunds.show', [
            'refund' => $refund, 'days' => $refund->order->lines->pluck('refund_days', 'variant_id'),
            'lines' => $lines->map(fn (InvoiceLine $l) => ['line' => $l, 'left' => round((float) $l->quantity - (float) ($credited[$l->id] ?? 0), 3), 'asked' => (float) ($asked[$l->id] ?? 0)])
                ->filter(fn (array $l) => $l['left'] > 0)->sortBy(fn (array $l) => $l['asked'] > 0 ? 0 : 1)->values(),
            'canManage' => $request->user()->can('invoices.create'),
            'locations' => Location::query()->forCompany($this->context->id())->get(),
            'methods' => Refunds::methods($refund->order) + ($refund->customer_id && ! $refund->customer->isGuest() ? ['credit' => 'Keep as credit on their account'] : []),
            'online' => Refunds::methods($refund->order) !== Payment::MANUAL,
            'paidWith' => Payment::query()->where('amount', '>', 0)->whereHas('allocations', fn ($q) => $q->whereIn('invoice_id', $invoices->modelKeys()))->latest('id')->value('method'),
        ]);
    }

    public function photo(Request $request, RefundRequest $refund, int $photo): StreamedResponse
    {
        abort_unless($request->user()->can('invoices.view'), 403);
        $path = $refund->abortUnlessInCurrentCompany()->photos[$photo] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function approve(Request $request, RefundRequest $refund): RedirectResponse
    {
        $this->manage($request, $refund);
        $data = $request->validate(['approve_note' => ['nullable', 'string', 'max:500']], [], ['approve_note' => 'note']);
        $this->refunds->approve($this->context->current(), $refund, $data['approve_note'] ?? null, $request->user());

        return to_route('sales.refunds.show', $refund)->with('status', "{$refund->number} is approved. Pay it when the goods are back.");
    }

    public function decline(Request $request, RefundRequest $refund): RedirectResponse
    {
        $this->manage($request, $refund);
        $data = $request->validate(['decline_note' => ['required', 'string', 'max:500']], ['decline_note.required' => 'Tell the customer why.']);
        $this->refunds->decline($this->context->current(), $refund, $data['decline_note'], $request->user());

        return to_route('sales.refunds.show', $refund)->with('status', "{$refund->number} is declined.");
    }

    public function pay(Request $request, RefundRequest $refund): RedirectResponse
    {
        $this->manage($request, $refund);
        $data = $request->validate([
            'quantities' => ['required', 'array'], 'quantities.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
            'method' => ['required', Rule::in([...array_keys(Refunds::methods($refund->order()->firstOrFail())), ...($refund->customer_id && ! $refund->customer->isGuest() ? ['credit'] : [])])],
            'restock' => ['nullable', 'boolean'], 'location_id' => ['nullable', 'required_if:restock,1', 'integer'], 'note' => ['nullable', 'string', 'max:500'],
        ], ['location_id.required_if' => 'Choose where the goods go back to.']);
        $location = ! empty($data['restock']) ? Location::query()->findOrFail($data['location_id']) : null;
        $skipped = $this->refunds->pay($this->context->current(), $refund, $data['quantities'], $location, $data['method'], $data['note'] ?? null, $request->user());

        return to_route('sales.refunds.show', $refund)->with('status', "{$refund->number} is refunded: ".Money::format($refund->credited).'.'.($skipped ? ' Not put back in stock (batch tracked): '.implode(', ', $skipped).'.' : ''));
    }

    private function manage(Request $request, RefundRequest $refund): void
    {
        abort_unless($request->user()->can('invoices.create'), 403);
        $refund->abortUnlessInCurrentCompany()->loadMissing('customer');
    }
}
