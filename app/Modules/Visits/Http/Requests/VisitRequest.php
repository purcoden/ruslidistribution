<?php

namespace App\Modules\Visits\Http\Requests;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VisitRequest extends FormRequest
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
            'user_id' => ['nullable', Rule::exists('company_users', 'user_id')->where('company_id', $companyId)->where('active', true)],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
            'purpose' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'Pilih customer yang dikunjungi.',
            'customer_id.exists' => 'Customer tidak ditemukan.',
            'date.required' => 'Isi tanggal kunjungan.',
            'date.after_or_equal' => 'Tanggal kunjungan tidak boleh sebelum hari ini.',
            'time.required' => 'Isi jam kunjungan.',
            'purpose.required' => 'Tulis tujuan kunjungan.',
        ];
    }
}
