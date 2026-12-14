<?php

namespace App\Modules\Tickets\Http\Requests;

use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Support\ItTeam;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Kunjungan cabang hanya bisa dibuat leader/staf IT.
        $dispatch = $this->user()?->can('dispatch', Ticket::class) ?? false;
        $onsite = $dispatch && $this->boolean('onsite');

        $this->merge([
            'onsite' => $onsite,
            'visit_at' => $onsite && filled($this->input('visit_date')) ? $this->input('visit_date').' '.($this->input('visit_time') ?: '09:00') : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'onsite' => ['boolean'],
            'visit_branch_id' => [Rule::requiredIf(fn () => $this->boolean('onsite')), 'nullable', Rule::exists('branches', 'id')->whereIn('company_id', $this->allowedCompanyIds())->where('active', true)],
            'visit_at' => ['nullable', 'date'],
            'assignee_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(Ticket::CATEGORIES))],
            'priority' => ['required', Rule::in(array_keys(Ticket::PRIORITIES))],
            'description' => ['required', 'string', 'max:3000'],
            'location' => ['nullable', 'string', 'max:150'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'attachments' => ['nullable', 'array', 'max:'.config('tickets.attachments.max')],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:'.config('tickets.attachments.max_kb')],
        ];
    }

    /**
     * Perusahaan yang cabangnya boleh dikunjungi: seluruh grup untuk tim IT, selain itu perusahaan aktif.
     *
     * @return list<int>
     */
    private function allowedCompanyIds(): array
    {
        $user = $this->user();

        return $user !== null ? app(ItTeam::class)->scopeCompanyIds($user) : array_filter([app(CompanyContext::class)->id()]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'Tulis ringkasan kendala.', 'title.max' => 'Ringkasan maksimal 150 karakter.',
            'category.required' => 'Pilih kategori kendala.', 'category.in' => 'Kategori tidak dikenal.',
            'priority.required' => 'Pilih tingkat prioritas.', 'priority.in' => 'Prioritas tidak dikenal.',
            'description.required' => 'Jelaskan kendalanya agar cepat ditangani.', 'description.max' => 'Penjelasan maksimal 3.000 karakter.',
            'visit_branch_id.required' => 'Pilih cabang yang dikunjungi.', 'visit_branch_id.exists' => 'Cabang tidak ditemukan.', 'attachments.max' => 'Maksimal '.config('tickets.attachments.max').' lampiran.', 'attachments.*.mimes' => 'Lampiran harus JPG, PNG, atau PDF.', 'attachments.*.max' => 'Lampiran maksimal '.((int) config('tickets.attachments.max_kb') / 1024).' MB.', 'attachments.*.uploaded' => 'Lampiran gagal diunggah.', 'location.max' => 'Lokasi maksimal 150 karakter.', 'contact_phone.max' => 'Nomor kontak maksimal 30 karakter.',
        ];
    }
}
