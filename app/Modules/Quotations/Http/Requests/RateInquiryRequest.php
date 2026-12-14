<?php

namespace App\Modules\Quotations\Http\Requests;

use App\Modules\Pipeline\Http\Requests\OpportunityRequest;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RateInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'opportunity_id' => ['nullable', Rule::exists('opportunities', 'id')->where('company_id', $companyId)],
            'service_type' => ['required', Rule::in(array_keys(OpportunityRequest::SERVICES))],
            'origin' => ['required', 'string', 'max:120'],
            'destination' => ['required', 'string', 'max:120'],
            'cargo' => ['required', 'string', 'max:255'],
            'volume' => ['nullable', 'string', 'max:120'],
            'ready_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'Pilih customer.',
            'service_type.required' => 'Pilih jenis layanan.',
            'origin.required' => 'Isi asal.',
            'destination.required' => 'Isi tujuan.',
            'cargo.required' => 'Isi deskripsi barang.',
        ];
    }
}
