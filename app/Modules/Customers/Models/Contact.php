<?php

namespace App\Modules\Customers\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Concerns\BelongsToCompany;
use App\Support\PhoneNumber;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * PIC (person in charge) milik customer. Nomor disimpan dalam format E.164 agar
 * balasan WhatsApp dan deteksi duplikat bisa dicocokkan.
 */
#[Fillable(['customer_id', 'name', 'job_title', 'phone_e164', 'whatsapp_e164', 'email', 'is_primary', 'active', 'consent_source'])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $attributes = [
        'is_primary' => false,
        'active' => true,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $contact): void {
            $contact->phone_e164 = PhoneNumber::normalize($contact->phone_e164);
            $contact->whatsapp_e164 = PhoneNumber::normalize($contact->whatsapp_e164);
            $contact->email = filled($contact->email) ? Str::lower(trim($contact->email)) : null;
        });

        static::creating(function (self $contact): void {
            // PIC pertama otomatis menjadi PIC utama.
            if (! self::query()->where('customer_id', $contact->customer_id)->exists()) {
                $contact->is_primary = true;
            }
        });

        static::saved(function (self $contact): void {
            if ($contact->is_primary) {
                self::query()->where('customer_id', $contact->customer_id)
                    ->whereKeyNot($contact->getKey())
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
            }
        });
    }

    protected static function newFactory(): ContactFactory
    {
        return ContactFactory::new();
    }

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
