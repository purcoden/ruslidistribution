<?php

namespace App\Modules\Campaigns\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu nomor WhatsApp Business (Cloud API) milik satu sales. Token API ada di .env, bukan di database.
 */
#[Fillable(['user_id', 'label', 'display_phone', 'phone_number_id', 'active'])]
class WaNumber extends Model
{
    use Auditable, BelongsToCompany;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
