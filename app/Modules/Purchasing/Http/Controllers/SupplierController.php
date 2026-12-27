<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierVariant;
use App\Rules\ValidAbn;
use App\Support\Abn;
use App\Support\ChangeSummary;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\AustralianState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;

class SupplierController extends Controller
{
    private const LABELS = [
        'code' => 'code', 'name' => 'name', 'abn' => 'ABN', 'country' => 'country', 'currency' => 'currency',
        'contact_name' => 'contact', 'email' => 'email', 'phone' => 'phone', 'address_line' => 'address',
        'city' => 'city', 'state' => 'state', 'postcode' => 'postcode', 'payment_terms_days' => 'payment terms (days)',
        'notes' => 'notes', 'active' => 'active',
    ];

    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('suppliers.view'), 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive,all'],
        ]);
        $term = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? 'active';

        $suppliers = Supplier::query()->forCurrentCompany()
            ->when($status !== 'all', fn (Builder $q) => $q->where('active', $status === 'active'))
            ->when($term !== '', function (Builder $q) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('suppliers.index', [
            'suppliers' => $suppliers,
            'filters' => ['q' => $filters['q'] ?? null, 'status' => $filters['status'] ?? null],
            'canCreate' => $request->user()->can('suppliers.create'),
            'canUpdate' => $request->user()->can('suppliers.update'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('suppliers.create'), 403);

        return view('suppliers.form', $this->formData(null));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('suppliers.create'), 403);

        $supplier = new Supplier($this->validated($request));
        $supplier->company_id = $this->context->id();
        $supplier->code ??= Supplier::nextCode($supplier->company_id);
        $supplier->save();

        $this->logger->log(ActivityEvent::SupplierCreated, "Added supplier {$supplier->name} ({$supplier->code}).");

        return to_route('suppliers.index')->with('status', "{$supplier->name} added.");
    }

    public function show(Request $request, Supplier $supplier): View
    {
        abort_unless($request->user()->can('suppliers.view'), 403);
        $supplier->abortUnlessInCurrentCompany();
        $canSeeOrders = $request->user()->can('purchasing.view');

        return view('suppliers.show', [
            'supplier' => $supplier,
            'openOrders' => $canSeeOrders ? PurchaseOrder::query()->where('supplier_id', $supplier->id)->whereIn('status', PurchaseOrder::OPEN)
                ->with('location:id,name')->latest('id')->limit(50)->get() : null,
            'prices' => $request->user()->can('products.costs') ? SupplierVariant::query()->where('supplier_id', $supplier->id)
                ->with(['variant.product', 'unit'])->orderByDesc('last_ordered_at')->limit(200)->get() : null,
            'productCount' => $request->user()->can('products.view') ? Product::query()->where('supplier_id', $supplier->id)->where('active', true)->count() : null,
            'canUpdate' => $request->user()->can('suppliers.update'),
            'canOrder' => $request->user()->can('purchasing.create') && $supplier->active,
        ]);
    }

    public function edit(Request $request, Supplier $supplier): View
    {
        abort_unless($request->user()->can('suppliers.update'), 403);

        return view('suppliers.form', $this->formData($supplier->abortUnlessInCurrentCompany()));
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        abort_unless($request->user()->can('suppliers.update'), 403);
        $supplier->abortUnlessInCurrentCompany();

        $data = $this->validated($request, $supplier);
        $data['code'] ??= $supplier->code;
        $supplier->fill($data);
        $changes = ChangeSummary::of($supplier, self::LABELS, ['active' => ChangeSummary::yesNo(...)]);
        $supplier->save();

        $this->logger->log(ActivityEvent::SupplierUpdated, $changes
            ? "Updated supplier {$supplier->name}: ".implode('; ', $changes).'.'
            : "Saved supplier {$supplier->name} with no changes.");

        return to_route('suppliers.show', $supplier)->with('status', "{$supplier->name} saved.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Supplier $supplier): array
    {
        $countries = Countries::getNames('en');
        $currencies = collect(Currencies::getNames('en'))->filter(fn ($name, $code) => strlen($code) === 3)
            ->map(fn ($name, $code) => "{$code} · {$name}");
        // The ones used most go first.
        $common = ['AUD', 'USD', 'NZD', 'CNY', 'IDR', 'EUR'];

        return [
            'supplier' => $supplier,
            'countries' => ['AU' => $countries['AU']] + $countries,
            'currencies' => $currencies->only($common)->sortBy(fn ($v, $k) => array_search($k, $common))->all() + $currencies->except($common)->all(),
            'states' => AustralianState::options(),
            'nextCode' => Supplier::nextCode($this->context->id()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        $request->merge([
            'abn' => filled($request->input('abn')) ? Abn::normalise($request->input('abn')) : null,
            'code' => filled($request->input('code')) ? strtoupper(trim($request->input('code'))) : null,
        ]);
        $local = $request->input('country', 'AU') === 'AU';

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9._-]+$/', Rule::unique('suppliers')->where('company_id', $this->context->id())->ignore($supplier)],
            'name' => ['required', 'string', 'max:190'],
            'country' => ['required', 'string', 'size:2', Rule::in(Countries::getCountryCodes())],
            'abn' => ['nullable', 'string', $local ? new ValidAbn : 'prohibited'],
            'currency' => ['required', 'string', 'size:3', Rule::in(Currencies::getCurrencyCodes())],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line' => ['nullable', 'string', 'max:190'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => $local ? ['nullable', Rule::enum(AustralianState::class)] : ['nullable', 'string', 'max:60'],
            'postcode' => $local ? ['nullable', 'digits:4'] : ['nullable', 'string', 'max:12'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'active' => ['boolean'],
        ], [
            'name.required' => 'Please enter the supplier name.',
            'code.regex' => 'Use letters, numbers, dots, dashes or underscores in the code.',
            'abn.prohibited' => 'Only Australian suppliers have an ABN.',
            'postcode.digits' => 'An Australian postcode has 4 digits.',
        ]);

        return $data + ['active' => true];
    }
}
