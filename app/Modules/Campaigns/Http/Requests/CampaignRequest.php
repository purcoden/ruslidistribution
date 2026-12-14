<?php

namespace App\Modules\Campaigns\Http\Requests;

use App\Modules\Campaigns\Support\EmailBlocks;
use App\Support\CompanyContext;
use App\Support\Enums\CampaignChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CampaignRequest extends FormRequest
{
    /** @var list<mixed> */
    private array $rawBlocks = [];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $lines = fn ($v) => array_values(array_filter(array_map('trim', is_array($v) ? $v : (preg_split('/\R/', (string) $v) ?: [])), 'strlen'));

        $blocks = $this->input('blocks');
        $this->rawBlocks = is_array($blocks) ? array_values($blocks) : [];

        $this->merge([
            'blocks' => is_array($blocks) ? EmailBlocks::normalize($blocks) : null,
            'subject_variants' => $lines($this->input('subject_variants')),
            'wa_params' => $lines($this->input('wa_params')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        $email = $this->input('channel') === CampaignChannel::Email->value;

        return [
            'name' => ['required', 'string', 'max:255'],
            'channel' => ['required', Rule::enum(CampaignChannel::class)],
            'subject_variants' => [$email ? 'required' : 'nullable', 'array', 'max:5'],
            'subject_variants.*' => ['string', 'max:200'],
            'preheader' => ['nullable', 'string', 'max:150'],
            'blocks' => ['nullable', 'array', 'max:'.EmailBlocks::MAX_BLOCKS],
            'body' => ['nullable', 'string', 'max:10000', Rule::requiredIf($email && ! filled($this->input('blocks')))],
            'wa_number_id' => [$email ? 'nullable' : 'required', Rule::exists('wa_numbers', 'id')->where('company_id', $companyId)],
            'wa_template' => [$email ? 'nullable' : 'required', 'regex:/^[a-z0-9_]{1,120}$/'],
            'wa_language' => ['nullable', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'],
            'wa_params' => ['nullable', 'array', 'max:10'],
            'wa_params.*' => ['string', 'max:200'],
            'audience' => ['nullable', 'array'],
            'audience.tier' => ['nullable', 'array'],
            'audience.tier.*' => ['in:A,B,C'],
            'audience.status' => ['nullable', 'array'],
            'audience.status.*' => ['in:prospect,active,inactive'],
            'audience.industry' => ['nullable', 'string', 'max:80'],
            'audience.city' => ['nullable', 'string', 'max:80'],
            'audience.branch_id' => ['nullable', Rule::exists('branches', 'id')->where('company_id', $companyId)],
        ];
    }

    /**
     * Tautan tombol/gambar harus https; yang lain dibuang oleh normalisasi, jadi beri tahu penulisnya.
     */
    public function after(): array
    {
        return [function ($validator): void {
            if (count($this->rawBlocks) > EmailBlocks::MAX_BLOCKS) {
                $validator->errors()->add('blocks', 'Maksimal '.EmailBlocks::MAX_BLOCKS.' blok.');
            }

            foreach ($this->rawBlocks as $i => $b) {
                foreach (['url', 'link'] as $key) {
                    $url = trim((string) ($b[$key] ?? ''));

                    if ($url !== '' && EmailBlocks::safeUrl($url) === null) {
                        $validator->errors()->add('blocks', 'Blok '.($i + 1).': tautan harus diawali https://.');
                    }
                }

                if (($b['type'] ?? '') === 'button' && (blank($b['label'] ?? null) || blank($b['url'] ?? null))) {
                    $validator->errors()->add('blocks', 'Blok '.($i + 1).': tombol butuh teks dan tautan.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama campaign wajib diisi.',
            'channel.required' => 'Pilih kanal.',
            'subject_variants.required' => 'Isi minimal satu subjek.',
            'subject_variants.max' => 'Maksimal 5 variasi subjek.',
            'body.required' => 'Isi email wajib diisi: tambahkan minimal satu blok.',
            'blocks.max' => 'Maksimal '.EmailBlocks::MAX_BLOCKS.' blok.',
            'wa_number_id.required' => 'Pilih nomor WhatsApp pengirim.',
            'wa_template.required' => 'Isi nama template WhatsApp yang sudah disetujui Meta.',
            'wa_template.regex' => 'Nama template hanya huruf kecil, angka, dan garis bawah.',
        ];
    }
}
