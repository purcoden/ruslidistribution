<?php

namespace App\Modules\Imports\Support;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Support\Tiers;
use App\Rules\ValidAbn;
use App\Support\Abn;
use App\Support\Enums\AustralianState;
use Illuminate\Validation\Rule;

/**
 * Customers are shared by the three companies: a row whose email belongs to an existing customer adds that
 * customer to this company instead of creating a second one.
 */
final class CustomerImporter extends Importer
{
    public function type(): string
    {
        return 'customers';
    }

    public function label(): string
    {
        return 'Customers';
    }

    public function permission(): string
    {
        return 'customers.create';
    }

    public function indexRoute(): string
    {
        return 'customers.index';
    }

    public function columns(): array
    {
        return [
            'code' => ['Code', false, 'Leave blank for the next number (C00001…).', ''],
            'type' => ['Type', false, '“business” or “individual”. Blank = business when there is an ABN or contact name.', 'business'],
            'name' => ['Name', true, 'Person or business name.', 'Corner Mart'],
            'contact_name' => ['Contact name', false, 'Businesses only.', 'Sam Lee'],
            'abn' => ['ABN', false, '', '51 824 753 556'],
            'email' => ['Email', false, 'One customer per email across all companies.', 'sam@example.com'],
            'phone' => ['Phone', false, '', '0412 345 678'],
            'notes' => ['Notes', false, '', ''],
            'address_line' => ['Address', false, 'Delivery address. When given, suburb, state and postcode are needed too.', '5 Market Rd'],
            'suburb' => ['Suburb', false, '', 'Flemington'],
            'state' => ['State', false, 'NSW, VIC, QLD, WA, SA, TAS, ACT or NT.', 'NSW'],
            'postcode' => ['Postcode', false, '4 digits.', '2140'],
            'instructions' => ['Delivery instructions', false, '', 'Rear loading dock'],
        ];
    }

    public function check(array $rows, Company $company, User $user): ImportCheck
    {
        $check = new ImportCheck;
        $emails = collect($rows)->pluck('values.email')->map(fn ($e) => mb_strtolower(trim((string) $e)))->filter()->unique();
        $existing = Customer::query()->whereIn('email', $emails)->with(['profiles' => fn ($q) => $q->where('company_id', $company->id)])->get()->keyBy('email');
        $codes = CustomerProfile::query()->where('company_id', $company->id)->pluck('code')->map(fn ($c) => strtoupper($c))->flip();
        $seenEmails = [];
        $seenCodes = [];

        foreach ($rows as ['row' => $row, 'values' => $v]) {
            $v['email'] = mb_strtolower(trim($v['email']));
            $v['abn'] = filled($v['abn']) ? Abn::normalise($v['abn']) : '';
            $v['code'] = strtoupper(trim($v['code']));
            $v['state'] = strtoupper(trim($v['state']));
            $v['type'] = mb_strtolower(trim($v['type'])) ?: ($v['abn'] !== '' || filled($v['contact_name']) ? 'business' : 'individual');
            $hasAddress = filled($v['address_line'].$v['suburb'].$v['postcode']);
            $address = $hasAddress ? 'required' : 'nullable';

            foreach ($this->validateRow($v, [
                'code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9._-]+$/'],
                'type' => ['required', Rule::in(array_keys(Customer::TYPES))],
                'name' => ['required', 'string', 'max:190'],
                'contact_name' => ['nullable', 'string', 'max:120'],
                'abn' => ['nullable', 'string', new ValidAbn],
                'email' => ['nullable', 'email:rfc', 'max:190'],
                'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 +()\-]+$/'],
                'notes' => ['nullable', 'string', 'max:2000'],
                'address_line' => [$address, 'string', 'max:190'],
                'suburb' => [$address, 'string', 'max:80'],
                'state' => [$address, Rule::enum(AustralianState::class)],
                'postcode' => [$address, 'digits:4'],
                'instructions' => ['nullable', 'string', 'max:190'],
            ], ['type.in' => 'Type must be “business” or “individual”.']) as $message) {
                $check->fail($row, $message);
            }

            $customer = $v['email'] !== '' ? $existing->get($v['email']) : null;
            if ($customer?->profiles->isNotEmpty()) {
                $check->fail($row, "{$v['email']} is already a customer of {$company->name}.");
            }
            if ($v['email'] !== '' && isset($seenEmails[$v['email']])) {
                $check->fail($row, "{$v['email']} is in the file twice (row {$seenEmails[$v['email']]}).");
            }
            if ($v['code'] !== '' && (isset($codes[$v['code']]) || isset($seenCodes[$v['code']]))) {
                $check->fail($row, "Code {$v['code']} is already used.");
            }
            $seenEmails[$v['email']] ??= $row;
            $seenCodes[$v['code']] = true;

            $check->items[] = ['row' => $row, 'customer_id' => $customer?->id, 'has_address' => $hasAddress] + $v;
            $check->preview[] = [
                'row' => $row, 'title' => $v['name'], 'subtitle' => implode(' · ', array_filter([ucfirst($v['type']), $v['email'], $v['phone']])),
                'note' => $customer ? "Already a customer in another company ({$customer->name}): added to {$company->name}." : null,
            ];
        }

        return $check;
    }

    public function import(ImportCheck $check, Company $company, User $user): int
    {
        $next = (int) substr(CustomerProfile::nextCode($company->id), 1);
        $level = Tiers::startingId($company);

        foreach ($check->items as $v) {
            $customer = $v['customer_id'] ? Customer::query()->findOrFail($v['customer_id']) : Customer::query()->create([
                'type' => $v['type'],
                'name' => trim($v['name']),
                'contact_name' => $v['type'] === 'business' ? ($v['contact_name'] ?: null) : null,
                'abn' => $v['abn'] ?: null,
                'email' => $v['email'] ?: null,
                'phone' => $v['phone'] ?: null,
            ]);

            $customer->profiles()->create([
                'company_id' => $company->id,
                'code' => $v['code'] ?: $this->freeCode($company->id, $next),
                'status' => 'active',
                'price_level_id' => $level,
                'notes' => $v['notes'] ?: null,
            ]);

            if ($v['has_address']) {
                $customer->addresses()->create([
                    'company_id' => $company->id, 'recipient' => trim($v['contact_name'] ?: $v['name']), 'phone' => $v['phone'] ?: null,
                    'address_line' => $v['address_line'], 'suburb' => $v['suburb'], 'state' => $v['state'], 'postcode' => $v['postcode'],
                    'instructions' => $v['instructions'] ?: null, 'is_default' => true,
                ]);
            }
        }

        return count($check->items);
    }

    private function freeCode(int $companyId, int &$next): string
    {
        do {
            $code = 'C'.str_pad((string) $next++, 5, '0', STR_PAD_LEFT);
        } while (CustomerProfile::query()->where('company_id', $companyId)->where('code', $code)->exists());

        return $code;
    }
}
