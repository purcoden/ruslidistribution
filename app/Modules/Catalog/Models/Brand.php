<?php

namespace App\Modules\Catalog\Models;

use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class Brand extends Model
{
    use BelongsToCompany;

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return array<int, string>
     */
    public static function options(): array
    {
        return self::query()->forCurrentCompany()->orderBy('name')->pluck('name', 'id')->all();
    }
}
