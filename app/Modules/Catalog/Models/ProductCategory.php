<?php

namespace App\Modules\Catalog\Models;

use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Two levels at most: a top-level category and its subcategories.
 */
#[Fillable(['name', 'parent_id'])]
class ProductCategory extends Model
{
    use BelongsToCompany;

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    /**
     * "Drinks › Juice".
     */
    public function fullName(): string
    {
        return $this->parent ? "{$this->parent->name} › {$this->name}" : $this->name;
    }

    /**
     * Options for a select, subcategories under their parent.
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::query()->forCurrentCompany()->whereNull('parent_id')->with('children')->orderBy('name')->get() as $top) {
            $options[$top->id] = $top->name;

            foreach ($top->children as $child) {
                $options[$child->id] = "{$top->name} › {$child->name}";
            }
        }

        return $options;
    }
}
