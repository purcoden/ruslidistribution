<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Location;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Support\InvoiceService;
use App\Support\CompanyContext;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    private const FILTERS = ['open' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'credit' => 'Credit notes'];

    public function __construct(private readonly CompanyContext $context, private readonly InvoiceService $service) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('invoices.view'), 403);
        $filters = $request->validate(['status' => ['nullable', Rule::in(array_keys(self::FILTERS))], 'q' => ['nullable', 'string', 'max:60']]);
        $term = trim($filters['q'] ?? '');

        $invoices = Invoice::query()->forCurrentCompany()
            ->when($filters['status'] ?? null, fn (Builder $q, $s) => match ($s) {
                'open' => $q->open(),
                'overdue' => $q->open()->whereDate('due_date', '<', today()),
                'paid' => $q->where('type', 'invoice')->whereRaw('total - amount_paid - amount_credited <= 0'),
                'credit' => $q->where('type', 'credit_note'),
            })
            ->when($term !== '', fn (Builder $q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('customer_name', 'like', '%'.addcslashes($term, '%_\\').'%')))
            ->latest('id')->paginate(25)->withQueryString();

        return view('sales.invoices.index', [
            'invoices' => $invoices, 'companies' => collect([$this->context->current()]), 'statuses' => array_map(fn ($l) => [$l], self::FILTERS),
            'filters' => $filters + ['status' => null, 'q' => null, 'company' => null],
        ]);
    }

    public function show(Request $request, Invoice $invoice): View
    {
        abort_unless($request->user()->can('invoices.view'), 403);
        $invoice->abortUnlessInCurrentCompany()->load(['lines', 'customer', 'order', 'original', 'creditNotes', 'allocations.payment']);

        return view('sales.invoices.show', ['invoice' => $invoice, 'canManage' => $request->user()->can('invoices.create')]);
    }

    public function pdf(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->can('invoices.view'), 403);
        $invoice->abortUnlessInCurrentCompany()->load(['lines', 'customer', 'original']);

        return Pdf::loadView('sales.invoices.pdf', ['invoice' => $invoice, 'company' => $this->context->current()])->setPaper('a4')
            ->stream(($invoice->isCreditNote() ? 'Credit note ' : 'Tax invoice ').$invoice->number.'.pdf');
    }

    public function credit(Request $request, Invoice $invoice): View
    {
        abort_unless($request->user()->can('invoices.create'), 403);
        $invoice->abortUnlessInCurrentCompany()->load('lines');
        abort_if($invoice->isCreditNote(), 403);

        $credited = InvoiceLine::query()->whereIn('source_line_id', $invoice->lines->modelKeys())->selectRaw('source_line_id, sum(quantity) as qty')->groupBy('source_line_id')->pluck('qty', 'source_line_id');

        return view('sales.invoices.credit', ['invoice' => $invoice, 'credited' => $credited, 'locations' => Location::query()->forCompany($this->context->id())->get()]);
    }

    public function storeCredit(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($request->user()->can('invoices.create'), 403);
        $invoice->abortUnlessInCurrentCompany();
        $data = $request->validate([
            'quantities' => ['required', 'array'], 'quantities.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
            'restock' => ['nullable', 'boolean'], 'location_id' => ['nullable', 'required_if:restock,1', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], ['location_id.required_if' => 'Choose where the goods go back to.']);

        $location = ! empty($data['restock']) ? Location::query()->findOrFail($data['location_id']) : null;
        $note = $this->service->creditNote($this->context->current(), $invoice, $data['quantities'], $location, $data['reason'] ?? null, $request->user());
        $message = "{$note->number} issued for ".Money::format($note->total).'.'.($note->not_restocked ? ' Not restocked (batch tracked): '.implode(', ', $note->not_restocked).'.' : '');

        return to_route('sales.invoices.show', $invoice)->with('status', $message);
    }
}
