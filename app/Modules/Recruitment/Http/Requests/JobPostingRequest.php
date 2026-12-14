<?php

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Models\JobPosting;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class JobPostingRequest extends FormRequest
{
    public const QUESTION_TYPES = ['yes_no' => 'Ya / Tidak', 'number' => 'Angka', 'choice' => 'Pilihan', 'text' => 'Teks bebas'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $questions = [];

        foreach (array_slice((array) $this->input('questions', []), 0, 15) as $row) {
            $label = trim((string) ($row['label'] ?? ''));

            if ($label === '') {
                continue;
            }

            $type = array_key_exists($row['type'] ?? '', self::QUESTION_TYPES) ? $row['type'] : 'text';
            $options = $type === 'choice' ? $this->list($row['options'] ?? '', ',') : [];
            $rule = match ($type) {
                'yes_no' => in_array($row['rule_answer'] ?? '', ['yes', 'no'], true) ? ['answer' => $row['rule_answer']] : [],
                'number' => array_filter(['min' => $this->num($row['rule_min'] ?? null), 'max' => $this->num($row['rule_max'] ?? null)], fn ($v) => $v !== null),
                'choice' => ($accept = array_values(array_intersect($this->list($row['rule_accept'] ?? '', ','), $options))) ? ['accept' => $accept] : [],
                default => [],
            };

            $questions[] = [
                'key' => preg_match('/^q[a-z0-9]{4,10}$/', (string) ($row['key'] ?? '')) ? $row['key'] : 'q'.Str::lower(Str::random(6)),
                'label' => mb_substr($label, 0, 160), 'type' => $type, 'required' => ! empty($row['required']),
                'options' => $options, 'knockout' => $rule ?: null,
            ];
        }

        $this->merge([
            'questions' => $questions,
            'must_have' => $this->list($this->input('must_have'), "\n"),
            'nice_to_have' => $this->list($this->input('nice_to_have'), "\n"),
            'auto_reject_knockout' => $this->boolean('auto_reject_knockout'),
            'cv_required' => $this->boolean('cv_required'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'title' => ['required', 'string', 'max:160'],
            'employment_type' => ['required', Rule::in(array_keys(JobPosting::TYPES))],
            'location' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'description' => ['nullable', 'string', 'max:8000'],
            'requirements' => ['nullable', 'string', 'max:8000'],
            'closes_on' => ['nullable', 'date_format:Y-m-d'],
            'screening_mode' => ['required', Rule::in(array_keys(JobPosting::MODES))],
            'auto_reject_knockout' => ['boolean'],
            'cv_required' => ['boolean'],
            'questions' => ['array', 'max:15'],
            'must_have' => ['array', 'max:30'],
            'must_have.*' => ['string', 'max:80'],
            'nice_to_have' => ['array', 'max:30'],
            'nice_to_have.*' => ['string', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return ['title.required' => 'Judul lowongan wajib diisi.', 'employment_type.required' => 'Pilih jenis hubungan kerja.', 'closes_on.date_format' => 'Tanggal penutupan tidak valid.'];
    }

    /** @return list<string> */
    private function list(mixed $value, string $separator): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($v) => mb_substr(trim($v), 0, 80), explode($separator, str_replace("\r", '', (string) $value))), fn ($v) => $v !== '')));
    }

    private function num(mixed $value): int|float|null
    {
        return is_numeric(str_replace(',', '.', (string) $value)) && $value !== '' ? 0 + str_replace(',', '.', (string) $value) : null;
    }
}
