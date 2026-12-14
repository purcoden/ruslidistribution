<?php

namespace App\Modules\Customers\Http\Requests;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class ContactRequest extends FormRequest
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
        $phone = function (string $message): \Closure {
            return function (string $attribute, mixed $value, \Closure $fail) use ($message): void {
                if (filled($value) && PhoneNumber::normalize($value) === null) {
                    $fail($message);
                }
            };
        };

        return [
            'name' => ['required', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:80'],
            'phone_e164' => ['nullable', 'string', 'max:40', $phone('Nomor telepon tidak valid.')],
            'whatsapp_e164' => ['nullable', 'string', 'max:40', $phone('Nomor WhatsApp tidak valid.')],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'is_primary' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama PIC wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ];
    }
}
