<?php

namespace App\Modules\Quotations\Models;

use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['position', 'title'])]
class QuotationSection extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class, 'section_id')->orderBy('position');
    }
}
