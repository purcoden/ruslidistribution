<?php

namespace App\Modules\Tasks\Http\Requests;

use App\Support\CompanyContext;
use App\Support\Enums\TaskPriority;
use App\Support\Enums\TaskType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(TaskType::class)],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'priority' => ['nullable', Rule::enum(TaskPriority::class)],
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'opportunity_id' => ['nullable', Rule::exists('opportunities', 'id')->where('company_id', $companyId)],
            'assignee_id' => ['nullable', Rule::exists('company_users', 'user_id')->where('company_id', $companyId)->where('active', true)],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Judul task wajib diisi.',
            'due_date.required' => 'Tanggal jatuh tempo wajib diisi.',
            'due_date.date_format' => 'Format tanggal tidak valid.',
            'due_time.date_format' => 'Format jam tidak valid.',
        ];
    }
}
