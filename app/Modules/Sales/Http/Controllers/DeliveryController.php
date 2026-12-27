<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Sales\Models\DeliveryNote;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\DeliveryService;
use App\Support\CompanyContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DeliveryController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly DeliveryService $service) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('deliveries.view'), 403);
        $filters = $request->validate(['status' => ['nullable', Rule::in(array_keys(DeliveryNote::STATUSES))], 'q' => ['nullable', 'string', 'max:60']]);
        $term = trim($filters['q'] ?? '');

        $notes = DeliveryNote::query()->forCurrentCompany()
            ->when($filters['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
            ->when($term !== '', fn (Builder $q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->with(['customer:id,name', 'order:id,number'])->latest('id')->paginate(25)->withQueryString();

        return view('sales.deliveries.index', [
            'notes' => $notes,
            'companies' => collect([$this->context->current()]),
            'filters' => $filters + ['status' => null, 'q' => null, 'company' => null],
            'ready' => SalesOrder::query()->forCurrentCompany()->where('status', 'confirmed')->where('channel', '!=', 'pos')->with(['customer:id,name', 'payments.allocations', 'invoices'])
                ->orderByRaw('delivery_date is null')->orderBy('delivery_date')->orderBy('id')->limit(30)->get(),
        ]);
    }

    public function create(Request $request, SalesOrder $order): View
    {
        abort_unless($request->user()->can('deliveries.create'), 403);
        $order->abortUnlessInCurrentCompany()->load('lines.variant.product', 'customer', 'destinations');
        abort_unless($order->status === 'confirmed', 403);

        // One delivery note goes to one address: pick which, starting with the first that still waits for goods.
        $waiting = $order->destinations->filter(fn ($d) => $order->lines->where('destination_id', $d->id)->contains(fn ($l) => $l->remainingBase() > 0))->values();
        $destination = $waiting->firstWhere('id', $request->integer('destination')) ?? $waiting->first();
        $lines = $destination ? $order->lines->where('destination_id', $destination->id)->values() : $order->lines;

        $locations = Location::query()->forCompany($this->context->id())->get();
        $levels = StockLevel::query()->whereIn('location_id', $locations->modelKeys())->whereIn('variant_id', $lines->pluck('variant_id'))->get()->groupBy('location_id');
        // Start where most of the goods are.
        $here = fn (Location $l) => $lines->sum(fn ($line) => max(0, min($line->remainingBase(), (float) $levels->get($l->id)?->firstWhere('variant_id', $line->variant_id)?->quantity)));
        $location = $locations->firstWhere('id', $request->integer('location')) ?? $locations->sortByDesc($here)->first();
        $stock = $location ? $levels->get($location->id, collect())->pluck('quantity', 'variant_id') : collect();

        return view('sales.deliveries.dispatch', [
            'order' => $order, 'lines' => $lines, 'destination' => $destination, 'waiting' => $waiting,
            'locations' => $locations, 'location' => $location, 'stock' => $stock,
            'owing' => $order->awaitsPayment() ? $order->outstanding() : 0.0, 'canSendUnpaid' => $request->user()->can('orders.approve'), 'canRecordPayment' => $request->user()->can('invoices.create'),
        ]);
    }

    public function store(Request $request, SalesOrder $order): RedirectResponse
    {
        abort_unless($request->user()->can('deliveries.create'), 403);
        $order->abortUnlessInCurrentCompany();
        $data = $request->validate([
            'location_id' => ['required', 'integer'],
            'notes' => ['nullable', 'string', 'max:300'],
            'unpaid' => ['nullable', 'boolean'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
        ], ['location_id.required' => 'Choose where the goods leave from.']);

        $location = Location::query()->findOrFail($data['location_id']);
        $done = $this->service->dispatch($this->context->current(), $order, $location, $data['quantities'], $data['notes'] ?? null, $request->user(), (bool) ($data['unpaid'] ?? false));

        $left = $order->fresh('lines')->lines->filter(fn ($l) => $l->destination_id && $l->destination_id !== $done['note']->destination_id && $l->remainingBase() > 0)->unique('destination_id')->count();

        return to_route('sales.deliveries.show', $done['note'])->with('status', "{$done['note']->number} dispatched. Invoice {$done['invoice']->number} issued for {$done['invoice']->total}."
            .($left ? " {$left} more ".($left === 1 ? 'address is' : 'addresses are').' still waiting for goods.' : ''));
    }

    public function show(Request $request, DeliveryNote $note): View
    {
        abort_unless($request->user()->can('deliveries.view'), 403);
        $note->abortUnlessInCurrentCompany()->load(['lines', 'order', 'customer', 'destination', 'location', 'dispatcher:id,name', 'invoice']);

        return view('sales.deliveries.show', ['note' => $note, 'canComplete' => $note->status === 'dispatched' && $request->user()->can('deliveries.create')]);
    }

    public function delivered(Request $request, DeliveryNote $note): RedirectResponse
    {
        abort_unless($request->user()->can('deliveries.create'), 403);
        $note->abortUnlessInCurrentCompany();
        $data = $request->validate(['received_by' => ['nullable', 'string', 'max:80']]);
        $this->service->markDelivered($note, $data['received_by'] ?? null, $request->user());

        return ($request->boolean('from_order') ? to_route('sales.orders.show', $note->sales_order_id) : to_route('sales.deliveries.show', $note))
            ->with('status', "{$note->number} marked as delivered.");
    }

    public function pdf(Request $request, DeliveryNote $note)
    {
        abort_unless($request->user()->can('deliveries.view'), 403);
        $note->abortUnlessInCurrentCompany()->load(['lines', 'order', 'customer', 'destination', 'location']);

        return Pdf::loadView('sales.deliveries.pdf', ['note' => $note, 'company' => $this->context->current()])->setPaper('a4')->stream("Delivery {$note->number}.pdf");
    }
}
