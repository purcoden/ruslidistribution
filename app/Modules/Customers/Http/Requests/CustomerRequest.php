<?php

namespace App\Modules\Customers\Http\Requests;

use App\Modules\Customers\Models\Customer;
use App\Support\CompanyContext;
use App\Support\Enums\CustomerStatus;
use App\Support\Enums\EntityType;
use App\Support\Enums\Tier;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'npwp' => Customer::normalizeNpwp($this->input('npwp')),
            'main_ports' => $this->splitList($this->input('main_ports')),
            'commodities' => $this->splitList($this->input('commodities')),
            'transport_modes' => array_values(array_filter((array) $this->input('transport_modes', []))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        $customer = $this->route('customer');

        return [
            'entity_type' => ['required', Rule::enum(EntityType::class)],
            'name' => ['required', 'string', 'max:255'],
            'npwp' => [
                'nullable', 'digits_between:15,16',
                Rule::unique('customers', 'npwp')->where('company_id', $companyId)->whereNull('deleted_at')->ignore($customer?->getKey()),
            ],
            'industry' => ['nullable', 'string', 'max:80'],
            'tier' => ['nullable', Rule::enum(Tier::class)],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:2000'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'owner_id' => ['nullable', Rule::exists('company_users', 'user_id')->where('company_id', $companyId)->where('active', true)],
            'status' => ['nullable', Rule::enum(CustomerStatus::class)],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'transport_modes' => ['array'],
            'transport_modes.*' => [Rule::in(['sea', 'air', 'land'])],
            'main_ports' => ['array', 'max:20'],
            'main_ports.*' => ['string', 'max:80'],
            'commodities' => ['array', 'max:20'],
            'commodities.*' => ['string', 'max:80'],
            'contract_ends_on' => ['nullable', 'date'],
            'last_order_on' => ['nullable', 'date'],
            'confirm_duplicate' => ['nullable', 'boolean'],

            // PIC pertama, hanya saat membuat customer.
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_title' => ['nullable', 'string', 'max:80'],
            'contact_phone' => ['nullable', 'string', 'max:40', $this->phoneRule('Nomor telepon tidak valid.')],
            'contact_whatsapp' => ['nullable', 'string', 'max:40', $this->phoneRule('Nomor WhatsApp tidak valid.')],
            'contact_email' => ['nullable', 'email:rfc', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'npwp.digits_between' => 'NPWP harus 15 atau 16 digit.',
            'npwp.unique' => 'NPWP ini sudah terdaftar di perusahaan ini.',
            'entity_type.required' => 'Pilih jenis customer.',
            'contact_email.email' => 'Format email PIC tidak valid.',
        ];
    }

    private function phoneRule(string $message): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($message): void {
            if (filled($value) && PhoneNumber::normalize($value) === null) {
                $fail($message);
            }
        };
    }

    /**
     * @return list<string>
     */
    private function splitList(mixed $value): array
    {
        $items = is_array($value) ? $value : preg_split('/[,\n]+/', (string) $value);

        return array_values(array_unique(array_filter(array_map('trim', $items ?: []), fn ($v) => $v !== '')));
    }
}
