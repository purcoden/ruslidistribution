<?php

namespace App\Modules\Messenger\Http\Requests;

use App\Modules\Messenger\Models\MessengerTask;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MessengerTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $stops = collect((array) $this->input('stops', []))
            ->filter(fn ($s) => is_array($s) && filled($s['name'] ?? null))
            ->map(fn (array $s) => array_map(fn ($v) => is_string($v) ? trim($v) : $v, $s))
            ->values()->all();

        $this->merge([
            'stops' => $stops,
            'proof' => ['photo' => $this->boolean('proof.photo'), 'receiver' => $this->boolean('proof.receiver'), 'signature' => $this->boolean('proof.signature')],
            'due_at' => filled($this->input('due_date')) ? $this->input('due_date').' '.($this->input('due_time') ?: '17:00') : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $company = app(CompanyContext::class)->id();

        return [
            'title' => ['required', 'string', 'max:200'],
            'kind' => ['required', Rule::in(array_keys(MessengerTask::KINDS))],
            'priority' => ['required', 'in:normal,urgent'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'proof' => ['required', 'array'],
            'proof.*' => ['boolean'],
            'due_at' => ['nullable', 'date'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('company_id', $company)],
            'assignee_id' => ['nullable', 'integer'],
            'stops' => ['required', 'array', 'min:1', 'max:8'],
            'stops.*.name' => ['required', 'string', 'max:200'],
            'stops.*.customer_id' => ['nullable', Rule::exists('customers', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            'stops.*.address' => ['nullable', 'string', 'max:500'],
            'stops.*.pic_name' => ['nullable', 'string', 'max:120'],
            'stops.*.pic_phone' => ['nullable', 'string', 'max:30'],
            'stops.*.items' => ['nullable', 'string', 'max:1000'],
            'stops.*.note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Isi judul tugas.', 'kind.required' => 'Pilih jenis tugas.', 'stops.required' => 'Isi minimal satu tujuan.', 'stops.min' => 'Isi minimal satu tujuan.',
            'stops.max' => 'Maksimal 8 tujuan per tugas.', 'stops.*.name.required' => 'Nama tujuan wajib diisi.', 'due_date.after_or_equal' => 'Tenggat tidak boleh sebelum hari ini.',
        ];
    }
}
