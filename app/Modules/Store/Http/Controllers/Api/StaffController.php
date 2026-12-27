<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Inventory\Models\Location;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\OrderPricer;
use App\Modules\Sales\Support\PosService;
use App\Modules\Sales\Support\Tiers;
use App\Modules\Store\Support\CartLines;
use App\Modules\Store\Support\StaffGate;
use App\Modules\Store\Support\StorefrontPresenter;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\AustralianState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The shop's cashier screen and partner list, for staff signed in to the admin panel.
 */
class StaffController extends Controller
{
    private const TENDERS = ['cash', 'card', 'bank_transfer', 'payid', 'account', 'square'];

    public function __construct(
        private readonly CompanyContext $context,
        private readonly StaffGate $staff,
        private readonly OrderPricer $pricer,
        private readonly PosService $pos,
        private readonly ActivityLogger $logger,
    ) {}

    public function partners(Request $request): JsonResponse
    {
        $this->staff->authorize($request, 'customers.view');
        $profiles = CustomerProfile::query()->where('company_id', $this->context->id())->where('status', '!=', 'blocked')
            ->with(['customer.addresses' => fn ($q) => $q->where('company_id', $this->context->id())->orderByDesc('is_default')])
            ->get()->sortBy(fn ($p) => $p->customer->name)->values();
        $counts = SalesOrder::query()->forCurrentCompany()->whereNotIn('status', ['cancelled', 'rejected'])
            ->selectRaw('customer_id, count(*) as n')->groupBy('customer_id')->pluck('n', 'customer_id');
        $profiles->each(fn ($p) => $p->setAttribute('orders_count', (int) ($counts[$p->customer_id] ?? 0)));

        return response()->json(['partners' => $profiles->map(fn ($p) => StorefrontPresenter::partner($p))]);
    }

    public function storePartner(Request $request): JsonResponse
    {
        $user = $this->staff->authorize($request, 'customers.create');
        $companyId = $this->context->id();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'ownerName' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9 +()-]{8,30}$/'],
            'address' => ['required', 'string', 'max:190'],
            'suburb' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::enum(AustralianState::class)],
            'postcode' => ['required', 'digits:4'],
            'tier' => ['required', Rule::in(StorefrontPresenter::TIERS)],
            'creditLimit' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
        ]);
        $canPrice = $user->can('pricing.update');
        $level = PriceLevel::query()->where('company_id', $companyId)->orderBy('sort')->orderBy('id')->skip(array_search($data['tier'], StorefrontPresenter::TIERS, true))->first();

        $profile = DB::transaction(function () use ($data, $companyId, $level, $canPrice) {
            $customer = Customer::query()->create(['type' => 'business', 'name' => $data['name'], 'contact_name' => $data['ownerName'], 'phone' => $data['phone']]);
            $customer->addresses()->create(['company_id' => $companyId, 'label' => 'Store', 'recipient' => $data['name'], 'phone' => $data['phone'], 'address_line' => $data['address'],
                'suburb' => $data['suburb'], 'state' => $data['state'], 'postcode' => $data['postcode'], 'is_default' => true]);

            // Price level and credit limit only when this person may set prices; otherwise staff set them in the panel.
            return $customer->profiles()->create(['company_id' => $companyId, 'code' => CustomerProfile::nextCode($companyId), 'status' => 'active',
                'price_level_id' => $canPrice ? $level?->id : Tiers::startingId($this->context->current()), 'credit_limit' => $canPrice ? ($data['creditLimit'] ?? null) : null]);
        });

        $this->logger->log(ActivityEvent::CustomerCreated, "Added customer {$data['name']} ({$profile->code}) from the shop’s cashier screen.");
        $profile->load(['customer.addresses']);

        return response()->json(['partner' => StorefrontPresenter::partner($profile)]);
    }

    public function quote(Request $request): JsonResponse
    {
        $this->staff->authorize($request, 'pos.create');
        $data = $request->validate(CartLines::rules() + ['partnerId' => ['nullable', 'integer'], 'discountPercent' => ['nullable', 'numeric', 'min:0', 'max:100']]);
        $company = $this->context->current();
        $profile = $this->partnerProfile($data['partnerId'] ?? null);
        $priced = $this->pricer->price($company, $profile, CartLines::toOrderLines($company->id, $data['items']), null, true, (float) ($data['discountPercent'] ?? 0), 'discount');

        return response()->json(CartLines::totals($priced, $data['items']) + ['belowCost' => $priced['below_cost']]);
    }

    public function sell(Request $request): JsonResponse
    {
        $user = $this->staff->authorize($request, 'pos.create');
        $data = $request->validate(CartLines::rules() + [
            'partnerId' => ['nullable', 'integer'],
            'discountPercent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tenders' => ['required', 'array', 'min:1', 'max:4'],
            'tenders.*.method' => ['required', Rule::in(self::TENDERS)],
            'tenders.*.amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'tenders.*.online_payment' => ['nullable', 'string', 'max:26'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $company = $this->context->current();
        $profile = $this->partnerProfile($data['partnerId'] ?? null);
        $location = Location::query()->forCompany($company->id)->where('code', config('store.pos_location'))->first()
            ?? Location::query()->forCompany($company->id)->firstOrFail();

        $sale = $this->pos->sell($company, $location, CartLines::toOrderLines($company->id, $data['items']), $data['tenders'], $profile?->customer, $user,
            (float) ($data['discountPercent'] ?? 0), $data['notes'] ?? null);

        $invoices = Invoice::query()->where('sales_order_id', $sale['order']->id)->get();

        return response()->json([
            'order' => StorefrontPresenter::order($sale['order']->fresh(), $invoices, StorefrontPresenter::tier($profile), true) + [
                'cashPaid' => collect($data['tenders'])->where('method', 'cash')->sum('amount') ?: null,
                'changeAmount' => $sale['change'] ?: null,
            ],
        ]);
    }

    public function orders(Request $request): JsonResponse
    {
        $this->staff->authorize($request, 'orders.view');
        $orders = SalesOrder::query()->forCurrentCompany()->with(['lines', 'destinations', 'customer', 'deliveryNotes', 'payments.allocations', 'invoices'])->latest('id')->limit(150)->get();
        $invoices = Invoice::query()->forCurrentCompany()->where('type', 'invoice')->whereIn('sales_order_id', $orders->modelKeys())->get()->groupBy('sales_order_id');

        return response()->json(['orders' => $orders->map(fn ($o) => StorefrontPresenter::order($o, $invoices[$o->id] ?? collect(), 'retail', true))->values()]);
    }

    private function partnerProfile(?int $customerId): ?CustomerProfile
    {
        if (! $customerId) {
            return null;
        }

        return CustomerProfile::query()->where('company_id', $this->context->id())->where('customer_id', $customerId)->with('customer')->firstOrFail();
    }
}
