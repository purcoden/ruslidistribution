<?php

namespace App\Modules\Quotations\Models;

use App\Models\User;
use App\Support\Casts\CurrencyCast;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Template quotation bersama satu perusahaan. Biaya internal sengaja tidak ikut tersimpan.
 */
#[Fillable(['created_by', 'name', 'title', 'currency', 'tax_rate', 'validity_days', 'terms', 'items'])]
class QuotationTemplate extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['currency' => CurrencyCast::class, 'tax_rate' => 'float', 'validity_days' => 'integer', 'items' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
