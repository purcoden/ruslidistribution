<?php

namespace App\Modules\Store\Support;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAddress;
use App\Support\Enums\AustralianState;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Who a web order is delivered to: one of the customer's saved addresses, or a recipient typed at checkout.
 * Items point at them by position ("destination").
 */
final class ShipTo
{
    public const MAX = 20;

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(int $companyId, int $customerId): array
    {
        return [
            'destinations' => ['exclude_unless:deliveryMethod,delivery', 'required', 'array', 'list', 'min:1', 'max:'.self::MAX],
            'destinations.*.addressId' => ['nullable', 'integer', Rule::exists('customer_addresses', 'id')->where('customer_id', $customerId)->where('company_id', $companyId)],
            'destinations.*.recipient' => ['required_without:destinations.*.addressId', 'nullable', 'string', 'max:120'],
            'destinations.*.phone' => ['required_without:destinations.*.addressId', 'nullable', 'string', 'max:30', 'regex:/^[0-9 +()-]{8,30}$/'],
            'destinations.*.email' => ['nullable', 'email', 'max:190'],
            'destinations.*.address' => ['required_without:destinations.*.addressId', 'nullable', 'string', 'max:190'],
            'destinations.*.suburb' => ['required_without:destinations.*.addressId', 'nullable', 'string', 'max:80'],
            'destinations.*.state' => ['required_without:destinations.*.addressId', 'nullable', Rule::enum(AustralianState::class)],
            'destinations.*.postcode' => ['required_without:destinations.*.addressId', 'nullable', 'digits:4'],
            'destinations.*.instructions' => ['nullable', 'string', 'max:255'],
            'destinations.*.save' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'destinations.required' => 'Choose or add a delivery address.',
            'destinations.max' => 'An order can go to '.self::MAX.' addresses at most.',
            'destinations.*.recipient.required_without' => 'Who receives the delivery?',
            'destinations.*.phone.required_without' => 'Add a phone number for the driver.',
            'destinations.*.phone.regex' => 'Enter a valid phone number.',
            'destinations.*.email.email' => 'Enter a valid email address.',
            'destinations.*.address.required_without' => 'Enter the street address.',
            'destinations.*.suburb.required_without' => 'Enter the suburb.',
            'destinations.*.state.required_without' => 'Choose the state.',
            'destinations.*.postcode.required_without' => 'Enter the postcode.',
            'destinations.*.postcode.digits' => 'An Australian postcode has 4 digits.',
        ];
    }

    /**
     * The recipients as the order keeps them. Every address needs at least one item and every item an address.
     *
     * @param  list<array<string, mixed>>  $destinations
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, ?string>>
     */
    public static function resolve(Customer $customer, array $destinations, array $items, ?string $phone): array
    {
        $used = array_unique(array_map(fn ($item) => (int) ($item['destination'] ?? 0), $items));
        foreach ($used as $i) {
            if (! isset($destinations[$i])) {
                throw ValidationException::withMessages(['destinations' => 'Choose an address for every item.']);
            }
        }
        foreach (array_keys($destinations) as $i) {
            if (! in_array($i, $used, true)) {
                throw ValidationException::withMessages(["destinations.{$i}.items" => 'No items go to this address. Add one, or remove the address.']);
            }
        }

        $addresses = CustomerAddress::query()->where('customer_id', $customer->id)->whereIn('id', array_filter(array_column($destinations, 'addressId')))->get()->keyBy('id');

        return array_map(function (array $to) use ($addresses, $customer, $phone) {
            if ($address = $addresses->get($to['addressId'] ?? null)) {
                return [
                    'recipient' => $address->recipient ?: $customer->name, 'phone' => $address->phone ?: ($phone ?: $customer->phone), 'email' => $address->email ?: $customer->email,
                    'address_line' => $address->address_line, 'suburb' => $address->suburb, 'state' => $address->state, 'postcode' => $address->postcode,
                    'instructions' => $address->instructions,
                ];
            }

            return [
                'recipient' => trim($to['recipient']), 'phone' => trim($to['phone']), 'email' => $to['email'] ?? null, 'address_line' => trim($to['address']),
                'suburb' => trim($to['suburb']), 'state' => $to['state'], 'postcode' => $to['postcode'], 'instructions' => $to['instructions'] ?? null,
            ];
        }, $destinations);
    }

    /**
     * Keeps the new recipients the customer asked to save, once each.
     *
     * @param  list<array<string, mixed>>  $destinations
     * @param  list<array<string, ?string>>  $resolved
     */
    public static function remember(Customer $customer, int $companyId, array $destinations, array $resolved): void
    {
        foreach ($destinations as $i => $to) {
            if (empty($to['save']) || ! empty($to['addressId'])) {
                continue;
            }
            $address = $resolved[$i];
            $customer->addresses()->firstOrCreate(
                ['company_id' => $companyId, 'recipient' => $address['recipient'], 'address_line' => $address['address_line'], 'postcode' => $address['postcode']],
                ['label' => mb_substr($address['recipient'], 0, 40), 'is_default' => ! $customer->addresses()->exists()] + $address,
            );
        }
    }
}
