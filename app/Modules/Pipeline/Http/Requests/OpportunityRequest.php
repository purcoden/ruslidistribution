<?php

namespace App\Modules\Pipeline\Http\Requests;

use App\Support\CompanyContext;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OpportunityRequest extends FormRequest
{
    public const SERVICES = [
        'ocean_fcl' => 'Ocean FCL',
        'ocean_lcl' => 'Ocean LCL',
        'air' => 'Air Freight',
        'customs' => 'Customs Clearance',
        'trucking' => 'Trucking',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'est_value_idr' => $this->filled('est_value_idr') ? preg_replace('/\D+/', '', (string) $this->input('est_value_idr')) : 0,
            'service_types' => array_values(array_filter((array) $this->input('service_types', []))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        $creating = $this->isMethod('POST');
        $phone = fn (string $msg) => function (string $a, mixed $v, \Closure $fail) use ($msg): void {
            if (filled($v) && PhoneNumber::normalize($v) === null) {
                $fail($msg);
            }
        };

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'service_types' => ['array'],
            'service_types.*' => [Rule::in(array_keys(self::SERVICES))],
            'est_value_idr' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'source_id' => ['nullable', Rule::exists('lead_sources', 'id')->where('active', true)],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('company_id', $companyId)],
        ];

        if ($creating) {
            $rules += [
                'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
                'owner_id' => ['nullable', Rule::exists('company_users', 'user_id')->where('company_id', $companyId)->where('active', true)],
                'confirm_duplicate' => ['nullable', 'boolean'],
                'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
                'customer_entity_type' => ['nullable', Rule::in(['company', 'person'])],
                'customer_industry' => ['nullable', 'string', 'max:80'],
                'customer_city' => ['nullable', 'string', 'max:80'],
                'contact_name' => ['nullable', 'string', 'max:255'],
                'contact_phone' => ['nullable', 'string', 'max:40', $phone('Nomor telepon tidak valid.')],
                'contact_whatsapp' => ['nullable', 'string', 'max:40', $phone('Nomor WhatsApp tidak valid.')],
                'contact_email' => ['nullable', 'email:rfc', 'max:255'],
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Judul opportunity wajib diisi.',
            'customer_name.required_without' => 'Pilih customer yang ada atau isi nama customer baru.',
            'contact_email.email' => 'Format email PIC tidak valid.',
            'est_value_idr.integer' => 'Nilai harus berupa angka.',
        ];
    }
}
