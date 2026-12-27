<?php

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Support\PriceRule;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A group price for customers: a general discount off the base price, plus fixed or discounted prices per item.
 */
#[Fillable(['name', 'discount_percent', 'sort', 'active'])]
class PriceLevel extends Model
{
    use BelongsToCompany;

    public const MAX = 10;

    protected function casts(): array
    {
        return ['discount_percent' => 'decimal:2', 'reach_at' => 'decimal:2', 'active' => 'boolean'];
    }

    public static function createDefaults(int $companyId): void
    {
        if (DB::table('price_levels')->where('company_id', $companyId)->exists()) {
            return;
        }

        foreach (['Level 1', 'Level 2', 'Level 3'] as $i => $name) {
            DB::table('price_levels')->insert(['company_id' => $companyId, 'name' => $name, 'discount_percent' => 0, 'sort' => $i, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PriceLevelPrice::class);
    }

    public function ruleLabel(): string
    {
        return (float) $this->discount_percent > 0 ? PriceRule::percent($this->discount_percent).' off base prices' : 'Base prices';
    }
}
