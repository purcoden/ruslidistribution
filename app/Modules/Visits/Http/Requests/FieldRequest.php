<?php

namespace App\Modules\Visits\Http\Requests;

use App\Modules\Pipeline\Http\Requests\OpportunityRequest;
use App\Support\Enums\VisitOutcome;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Check-in (dengan foto) dan check-out (dengan laporan) memakai satu request, dibedakan lewat rute.
 */
class FieldRequest extends FormRequest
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
        $rules = [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'client_time' => ['nullable', 'date'],
            'device_id' => ['nullable', 'string', 'max:64'],
            'occurred_at' => ['nullable', 'date'],
            'offline' => ['nullable', 'boolean'],
        ];

        if ($this->routeIs('visits.return')) {
            return $rules;
        }

        if ($this->routeIs('visits.check-in.store')) {
            return $rules + ['photo' => ['nullable', 'file', 'max:'.config('crm.visits.photo_max_kb')]];
        }

        return $rules + [
            'outcome' => ['required', Rule::enum(VisitOutcome::class)],
            'services' => ['nullable', 'array', 'max:12'],
            'services.*' => ['string', Rule::in(array_keys(OpportunityRequest::SERVICES))],
            'summary' => ['required', 'string', 'min:10', 'max:4000'],
            'obstacles' => ['nullable', 'string', 'max:2000'],
            'needs_special_rate' => ['nullable', 'boolean'],
            'wants_quotation' => ['nullable', 'boolean'],
            'next_follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'lat.required' => 'Lokasi belum terbaca. Aktifkan GPS dan izinkan akses lokasi.',
            'lng.required' => 'Lokasi belum terbaca. Aktifkan GPS dan izinkan akses lokasi.',
            'photo.required' => 'Ambil foto dengan kamera dulu.',
            'photo.max' => 'Foto terlalu besar.',
            'attachments.max' => 'Lampiran maksimal 3 berkas.',
            'attachments.*.mimes' => 'Lampiran harus JPG, PNG, atau PDF.',
            'attachments.*.max' => 'Lampiran maksimal 5 MB per berkas.',
            'outcome.required' => 'Pilih hasil kunjungan.',
            'summary.required' => 'Ringkasan kunjungan wajib diisi.',
            'summary.min' => 'Ringkasan minimal 10 karakter.',
        ];
    }
}
