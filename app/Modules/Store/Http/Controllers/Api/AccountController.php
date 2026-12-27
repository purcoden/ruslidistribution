<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\CustomerFavorite;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\InvoicePdf;
use App\Modules\Sales\Support\OrderProgress;
use App\Modules\Store\Http\Controllers\Api\Concerns\UsesCustomer;
use App\Modules\Store\Support\ShipTo;
use App\Modules\Store\Support\StorefrontPresenter;
use App\Support\CompanyContext;
use App\Support\Enums\AustralianState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * The signed-in customer's own profile, wishlist, orders and invoices. Nothing here reaches another customer.
 */
class AccountController extends Controller
{
    use UsesCustomer;

    public function __construct(private readonly CompanyContext $context) {}

    public function update(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9 +()-]{8,30}$/'],
            'city' => ['nullable', 'string', 'max:80'],
        ]);

        $account->update(['name' => $data['name'], 'city' => $data['city'] ?? $account->city]);
        $account->customer->update(['contact_name' => $data['name'], 'phone' => $data['phone']]);

        return response()->json(['ok' => true]);
    }

    /** News by email, on or off. */
    public function news(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $account->setNews($request->validate(['news' => ['required', 'boolean']])['news'], 'account');

        return response()->json(['ok' => true]);
    }

    public function password(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        if (! Hash::check($data['current_password'], $account->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password is not right.']);
        }
        $account->forceFill(['password' => $data['password']])->save();
        $request->session()->regenerate();

        return response()->json(['ok' => true]);
    }

    public function addAddress(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:40'],
            'recipient' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 +()-]{8,30}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['required', 'string', 'max:190'],
            'suburb' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::enum(AustralianState::class)],
            'postcode' => ['required', 'digits:4'],
        ]);
        $address = $account->customer->addresses()->create([
            'company_id' => $this->context->id(), 'label' => ($data['label'] ?? null) ?: 'Delivery',
            'recipient' => ($data['recipient'] ?? null) ?: $account->customer->name, 'phone' => ($data['phone'] ?? null) ?: $account->customer->phone, 'email' => $data['email'] ?? null,
            'address_line' => $data['address'], 'suburb' => $data['suburb'], 'state' => $data['state'], 'postcode' => $data['postcode'], 'is_default' => ShipTo::becomesDefault($account->customer, $data['recipient'] ?? null),
        ]);

        return response()->json(StorefrontPresenter::address($address, $account->customer));
    }

    /** Where this customer's orders go unless they choose otherwise. */
    public function defaultAddress(Request $request, int $address): JsonResponse
    {
        $customer = $this->account($request)->customer;
        $chosen = $customer->addresses()->findOrFail($address);
        DB::transaction(function () use ($customer, $chosen) {
            $customer->addresses()->whereKeyNot($chosen->id)->update(['is_default' => false]);
            $chosen->update(['is_default' => true]);
        });

        return response()->json(['ok' => true]);
    }

    public function favorites(Request $request): JsonResponse
    {
        return response()->json(['ids' => $this->account($request)->favorites()->pluck('variant_id')->map(fn ($id) => (string) $id)]);
    }

    public function toggleFavorite(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $data = $request->validate(['productId' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('company_id', $this->context->id())]]);
        $existing = $account->favorites()->where('variant_id', $data['productId'])->first();
        $existing ? $existing->delete() : CustomerFavorite::query()->create(['customer_account_id' => $account->id, 'variant_id' => $data['productId']]);

        return $this->favorites($request);
    }

    public function orders(Request $request): JsonResponse
    {
        $profile = $this->profile($request);
        $tier = StorefrontPresenter::tier($profile);
        $orders = SalesOrder::query()->forCurrentCompany()->where('customer_id', $profile->customer_id)
            ->with([...OrderProgress::PHOTO_RELATIONS, 'destinations', 'customer', 'deliveryNotes', 'payments.allocations', 'invoices'])->latest('id')->limit(100)->get();
        $invoices = Invoice::query()->forCurrentCompany()->where('customer_id', $profile->customer_id)->where('type', 'invoice')
            ->whereIn('sales_order_id', $orders->modelKeys())->get()->groupBy('sales_order_id');

        return response()->json(['orders' => $orders->map(fn ($o) => StorefrontPresenter::order($o, $invoices[$o->id] ?? collect(), $tier))->values()]);
    }

    public function invoicePdf(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->customer_id === $this->account($request)->customer_id && $invoice->company_id === $this->context->id(), 404);

        return InvoicePdf::make($invoice)->stream(InvoicePdf::name($invoice));
    }
}
