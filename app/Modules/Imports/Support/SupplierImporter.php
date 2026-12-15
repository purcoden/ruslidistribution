<?php

namespace App\Modules\Imports\Support;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Modules\Purchasing\Models\Supplier;
use App\Rules\ValidAbn;
use App\Support\Abn;
use App\Support\Enums\AustralianState;
use Illuminate\Validation\Rule;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;

final class SupplierImporter extends Importer
{
    public function type(): string
    {
        return 'suppliers';
    }

    public function label(): string
    {
        return 'Suppliers';
    }

    public function permission(): string
    {
        return 'suppliers.create';
    }

    public function indexRoute(): string
    {
        return 'suppliers.index';
    }

    public function columns(): array
    {
        return [
            'code' => ['Code', false, 'Leave blank for the next number (S0001, S0002…). Letters, numbers, dots, dashes.', 'S0101'],
            'name' => ['Name', true, 'Business name.', 'Golden Grain Trading Pty Ltd'],
            'country' => ['Country', false, 'Two-letter code (AU, CN, US) or the country name. Blank = AU.', 'AU'],
            'currency' => ['Currency', false, 'Three-letter code (AUD, USD, CNY). Blank = AUD.', 'AUD'],
            'abn' => ['ABN', false, 'Australian suppliers only.', '51 824 753 556'],
            'contact_name' => ['Contact name', false, '', 'Mei Lin'],
            'email' => ['Email', false, 'Purchase orders are sent here.', 'orders@example.com'],
            'phone' => ['Phone', false, '', '02 9000 0000'],
            'address_line' => ['Address', false, 'Street address.', '12 Example St'],
            'city' => ['City or suburb', false, '', 'Silverwater'],
            'state' => ['State', false, 'For Australia: NSW, VIC, QLD, WA, SA, TAS, ACT or NT.', 'NSW'],
            'postcode' => ['Postcode', false, 'For Australia: 4 digits.', '2128'],
            'payment_terms_days' => ['Payment terms (days)', false, 'Blank = 30. 0 means payment on order.', '30'],
            'notes' => ['Notes', false, '', ''],
        ];
    }

    public function check(array $rows, Company $company, User $user): ImportCheck
    {
        $check = new ImportCheck;
        $countryNames = array_change_key_case(array_flip(Countries::getNames('en')));
        $existingCodes = Supplier::query()->where('company_id', $company->id)->pluck('code')->map(fn ($c) => strtoupper($c))->flip();
        $existingNames = Supplier::query()->where('company_id', $company->id)->pluck('name')->map(fn ($n) => mb_strtolower($n))->flip();
        $seenCodes = [];
        $seenNames = [];

        foreach ($rows as ['row' => $row, 'values' => $v]) {
            $country = strtoupper(trim($v['country'] ?? '')) ?: 'AU';
            $country = strlen($country) === 2 ? $country : ($countryNames[mb_strtolower(trim($v['country']))] ?? $country);
            $local = $country === 'AU';
            $v['country'] = $country;
            $v['currency'] = strtoupper(trim($v['currency'] ?? '')) ?: 'AUD';
            $v['code'] = strtoupper(trim($v['code'] ?? ''));
            $v['abn'] = filled($v['abn'] ?? null) ? Abn::normalise($v['abn']) : '';
            $v['email'] = mb_strtolower(trim($v['email'] ?? ''));
            $v['state'] = $local ? strtoupper(trim($v['state'] ?? '')) : trim($v['state'] ?? '');

            foreach ($this->validateRow($v, [
                'code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9._-]+$/'],
                'name' => ['required', 'string', 'max:190'],
                'country' => ['required', Rule::in(Countries::getCountryCodes())],
                'currency' => ['required', Rule::in(Currencies::getCurrencyCodes())],
                'abn' => ['nullable', 'string', $local ? new ValidAbn : 'prohibited'],
                'contact_name' => ['nullable', 'string', 'max:120'],
                'email' => ['nullable', 'email:rfc', 'max:190'],
                'phone' => ['nullable', 'string', 'max:40'],
                'address_line' => ['nullable', 'string', 'max:190'],
                'city' => ['nullable', 'string', 'max:100'],
                'state' => $local ? ['nullable', Rule::enum(AustralianState::class)] : ['nullable', 'string', 'max:60'],
                'postcode' => $local ? ['nullable', 'digits:4'] : ['nullable', 'string', 'max:12'],
                'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
                'notes' => ['nullable', 'string', 'max:2000'],
            ], ['country.in' => 'Country isn’t a known country code or name.', 'abn.prohibited' => 'Only Australian suppliers have an ABN.']) as $message) {
                $check->fail($row, $message);
            }

            $name = mb_strtolower(trim($v['name'] ?? ''));
            if ($name !== '' && (isset($existingNames[$name]) || isset($seenNames[$name]))) {
                $check->fail($row, isset($seenNames[$name]) ? "“{$v['name']}” is in the file twice (row {$seenNames[$name]})." : "A supplier called “{$v['name']}” already exists.");
            }
            if ($v['code'] !== '' && (isset($existingCodes[$v['code']]) || isset($seenCodes[$v['code']]))) {
                $check->fail($row, "Code {$v['code']} is already used.");
            }
            $seenNames[$name] ??= $row;
            $seenCodes[$v['code']] = true;

            $check->items[] = ['row' => $row] + $v;
            $check->preview[] = ['row' => $row, 'title' => $v['name'] ?? '', 'subtitle' => implode(' · ', array_filter([$v['code'], $country, $v['currency'], $v['email']])), 'note' => null];
        }

        return $check;
    }

    public function import(ImportCheck $check, Company $company, User $user): int
    {
        $next = (int) substr(Supplier::nextCode($company->id), 1);

        foreach ($check->items as $v) {
            $supplier = new Supplier([
                'name' => trim($v['name']),
                'country' => $v['country'],
                'currency' => $v['currency'],
                'abn' => $v['abn'] ?: null,
                'contact_name' => $v['contact_name'] ?: null,
                'email' => $v['email'] ?: null,
                'phone' => $v['phone'] ?: null,
                'address_line' => $v['address_line'] ?: null,
                'city' => $v['city'] ?: null,
                'state' => $v['state'] ?: null,
                'postcode' => $v['postcode'] ?: null,
                'payment_terms_days' => ($v['payment_terms_days'] ?? '') === '' ? 30 : (int) $v['payment_terms_days'],
                'notes' => $v['notes'] ?: null,
                'active' => true,
            ]);
            $supplier->company_id = $company->id;
            $supplier->code = $v['code'] ?: $this->freeCode($company->id, $next);
            $supplier->save();
        }

        return count($check->items);
    }

    private function freeCode(int $companyId, int &$next): string
    {
        do {
            $code = 'S'.str_pad((string) $next++, 4, '0', STR_PAD_LEFT);
        } while (Supplier::query()->where('company_id', $companyId)->where('code', $code)->exists());

        return $code;
    }
}
