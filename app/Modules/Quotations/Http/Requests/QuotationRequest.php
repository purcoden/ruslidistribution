<?php

namespace App\Modules\Quotations\Http\Requests;

use App\Support\CompanyContext;
use App\Support\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawCurrency = mb_strtoupper(trim((string) $this->input('currency', 'IDR')));
        $currency = Currency::tryFrom($rawCurrency) ?? Currency::base();

        $items = collect((array) $this->input('items', []))
            ->filter(fn ($row) => is_array($row) && collect($row)->filter(fn ($v) => filled($v))->isNotEmpty())
            ->map(function (array $row) use ($currency): array {
                $money = fn ($v) => $v === null || $v === '' ? $v : $currency->toMinor($v);

                return array_replace($row, [
                    'unit_price' => $money($row['unit_price'] ?? null),
                    'unit_cost' => $money($row['unit_cost'] ?? null) ?: 0,
                    'qty' => isset($row['qty']) ? str_replace(',', '.', (string) $row['qty']) : null,
                ]);
            })
            ->values()->all();

        // Kurs kosong: pakai kurs terbaru dari Konfigurasi > Currency.
        $rate = $currency->isBase() ? 1 : (Currency::parseNumber($this->input('exchange_rate')) ?: $currency->rate);

        $this->merge([
            'items' => $items,
            'currency' => $rawCurrency,
            'exchange_rate' => $rate,
            'discount' => ($this->input('discount') === null || $this->input('discount') === '' ? 0 : ($currency->toMinor($this->input('discount')) ?? $this->input('discount'))) ?: 0,
            'pdf_options' => $this->has('pdf_options') ? [
                'section_subtotals' => $this->boolean('pdf_options.section_subtotals'),
                'combined_total' => $this->boolean('pdf_options.combined_total'),
                'hide_unit_prices' => $this->boolean('pdf_options.hide_unit_prices'),
                'signature' => $this->boolean('pdf_options.signature'),
            ] : null,
        ]);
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
            'rate_inquiry_id' => ['nullable', Rule::exists('rate_inquiries', 'id')->where('company_id', $companyId)],
            'title' => ['required', 'string', 'max:255'],
            'incoterm' => ['nullable', 'string', 'max:10'],
            'incoterm_place' => ['nullable', 'string', 'max:80'],
            'pdf_options' => ['nullable', 'array'],
            'currency' => ['required', Rule::in(Currency::codes())],
            'exchange_rate' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'tax_rate' => ['required', 'numeric', 'between:0,100'],
            'discount' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.section' => ['nullable', 'string', 'max:80'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'items.*.unit_price' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'items.*.unit_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'Pilih customer.',
            'title.required' => 'Judul penawaran wajib diisi.',
            'valid_until.required' => 'Isi tanggal berlaku.',
            'valid_until.after_or_equal' => 'Tanggal berlaku tidak boleh sebelum hari ini.',
            'exchange_rate.gt' => 'Kurs harus lebih dari nol.',
            'exchange_rate.required' => 'Isi kurs ke Rupiah.',
            'items.required' => 'Tambahkan minimal satu item.',
            'items.min' => 'Tambahkan minimal satu item.',
            'items.*.description.required' => 'Deskripsi item wajib diisi.',
            'items.*.qty.required' => 'Jumlah item wajib diisi.',
            'items.*.qty.gt' => 'Jumlah item harus lebih dari nol.',
            'items.*.unit_price.required' => 'Harga item wajib diisi.',
        ];
    }
}
