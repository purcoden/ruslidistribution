<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A shelf address such as A-01-03. Only the default place of an item: stock isn't counted per bin.
 */
#[Fillable(['code', 'active'])]
class Bin extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
