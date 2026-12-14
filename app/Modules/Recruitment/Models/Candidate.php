<?php

namespace App\Modules\Recruitment\Models;

use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Candidate extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected $hidden = ['cv_text'];

    protected function casts(): array
    {
        return ['consent_at' => 'datetime', 'erased_at' => 'datetime', 'cv_unreadable' => 'boolean'];
    }

    public static function emailKey(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function isErased(): bool
    {
        return $this->erased_at !== null;
    }

    /** Tautan WhatsApp (wa.me) dengan pesan awal; null bila tidak ada nomor. */
    public function whatsappUrl(string $message): ?string
    {
        return $this->phone_e164 ? 'https://wa.me/'.$this->phone_e164.'?text='.rawurlencode($message) : null;
    }
}
