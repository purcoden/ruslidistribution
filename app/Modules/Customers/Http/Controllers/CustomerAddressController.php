<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAddress;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\AustralianState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Delivery addresses of a customer for the current company. One of them is the default.
 */
class CustomerAddressController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function create(Request $request, Customer $customer): View
    {
        $this->authorizeFor($request, $customer);

        return view('customers.address-form', ['customer' => $customer, 'address' => null, 'states' => AustralianState::options()]);
    }

    public function store(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeFor($request, $customer);
        $data = $this->validated($request);

        DB::transaction(function () use ($customer, $data) {
            $first = ! $customer->addresses()->exists();
            $address = $customer->addresses()->make($data + ['company_id' => $this->context->id()]);
            $address->is_default = $first || $data['is_default'];
            $address->save();
            $address->is_default && $this->clearOtherDefaults($address);
        });

        $this->logger->log(ActivityEvent::CustomerAddressChanged, "Added an address for {$customer->name}: {$data['suburb']} {$data['state']}.");

        return to_route('customers.show', $customer)->with('status', 'Address added.');
    }

    public function edit(Request $request, Customer $customer, CustomerAddress $address): View
    {
        $this->authorizeFor($request, $customer, $address);

        return view('customers.address-form', ['customer' => $customer, 'address' => $address, 'states' => AustralianState::options()]);
    }

    public function update(Request $request, Customer $customer, CustomerAddress $address): RedirectResponse
    {
        $this->authorizeFor($request, $customer, $address);
        $data = $this->validated($request);

        DB::transaction(function () use ($address, $data) {
            // The default can only move to another address, never be switched off.
            $address->fill($data + ['is_default' => $address->is_default || $data['is_default']])->save();
            $address->is_default && $this->clearOtherDefaults($address);
        });

        $this->logger->log(ActivityEvent::CustomerAddressChanged, "Updated an address for {$customer->name}: {$address->suburb} {$address->state}.");

        return to_route('customers.show', $customer)->with('status', 'Address saved.');
    }

    public function makeDefault(Request $request, Customer $customer, CustomerAddress $address): RedirectResponse
    {
        $this->authorizeFor($request, $customer, $address);

        DB::transaction(function () use ($address) {
            $address->forceFill(['is_default' => true])->save();
            $this->clearOtherDefaults($address);
        });

        return to_route('customers.show', $customer)->with('status', 'Default address changed.');
    }

    public function destroy(Request $request, Customer $customer, CustomerAddress $address): RedirectResponse
    {
        $this->authorizeFor($request, $customer, $address);

        DB::transaction(function () use ($customer, $address) {
            $address->delete();

            if ($address->is_default) {
                $customer->addresses()->first()?->forceFill(['is_default' => true])->save();
            }
        });

        $this->logger->log(ActivityEvent::CustomerAddressChanged, "Deleted an address for {$customer->name}: {$address->suburb} {$address->state}.");

        return to_route('customers.show', $customer)->with('status', 'Address deleted.');
    }

    private function authorizeFor(Request $request, Customer $customer, ?CustomerAddress $address = null): void
    {
        abort_unless($request->user()->can('customers.update'), 403);
        abort_unless($customer->profile()->exists(), 404);
        abort_if($address && ($address->customer_id !== $customer->id || $address->company_id !== $this->context->id()), 404);
    }

    private function clearOtherDefaults(CustomerAddress $address): void
    {
        CustomerAddress::query()->where('customer_id', $address->customer_id)->where('company_id', $address->company_id)
            ->whereKeyNot($address->id)->update(['is_default' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'label' => ['nullable', 'string', 'max:40'],
            'recipient' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 +()\-]+$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'address_line' => ['required', 'string', 'max:190'],
            'suburb' => ['required', 'string', 'max:100'],
            'state' => ['required', Rule::enum(AustralianState::class)],
            'postcode' => ['required', 'digits:4'],
            'instructions' => ['nullable', 'string', 'max:255'],
            'is_default' => ['boolean'],
        ], [
            'recipient.required' => 'Who receives the delivery?',
            'address_line.required' => 'Please enter the street address.',
            'postcode.digits' => 'An Australian postcode has 4 digits.',
        ]) + ['is_default' => false];
    }
}
