<?php

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Sales\Support\PriceRule;
use App\Support\BelongsToCompany;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * A deal that applies by itself, without a code. What it takes off an order is worked out by Deals.
 */
#[Fillable(['name', 'kind', 'buy_quantity', 'get_quantity', 'percent', 'bundle_price', 'same_product', 'unit', 'scope', 'max_times', 'starts_on', 'ends_on', 'active'])]
class Promotion extends Model
{
    use BelongsToCompany;

    public const KINDS = ['buy_get' => 'Buy some, get some free or cheaper', 'percent' => 'Percentage off', 'bundle' => 'A number of items for one price'];

    public const SCOPES = ['products' => 'Chosen products', 'categories' => 'Chosen categories', 'all' => 'Everything in the store'];

    /** Which selling unit counts, for a company that sells by the pack and by the carton. */
    public const UNITS = ['single' => 'Single packs only', 'carton' => 'Cartons only'];

    protected function casts(): array
    {
        return [
            'buy_quantity' => 'integer', 'get_quantity' => 'integer', 'percent' => 'decimal:2', 'bundle_price' => 'decimal:2', 'same_product' => 'boolean',
            'max_times' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'active' => 'boolean',
        ];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'promotion_product');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ProductCategory::class, 'promotion_category');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeRunning(Builder $query, ?CarbonInterface $day = null): void
    {
        $day = ($day ?? today())->toDateString();
        $query->where('active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $day))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day));
    }

    /**
     * Promotions running today, with what they apply to. An order being changed also keeps the ones it already has.
     *
     * @param  list<int>  $keep
     * @return Collection<int, self>
     */
    public static function current(int $companyId, array $keep = []): Collection
    {
        return self::query()->where('company_id', $companyId)
            ->where(fn ($q) => $q->where(fn ($q) => $q->running())->when($keep, fn ($q) => $q->orWhereIn('id', $keep)))
            ->with(['products:id', 'categories:id', 'categories.children:id,parent_id'])->orderBy('id')->get();
    }

    /** @param  int  $unitFactor  how many pieces the selling unit holds */
    public function covers(int $productId, ?int $categoryId, int $unitFactor): bool
    {
        if (($this->unit === 'single' && $unitFactor > 1) || ($this->unit === 'carton' && $unitFactor <= 1)) {
            return false;
        }

        return $this->coversProduct($productId, $categoryId);
    }

    public function coversProduct(int $productId, ?int $categoryId): bool
    {
        return match ($this->scope) {
            'all' => true,
            'categories' => $categoryId !== null && $this->categories->contains(fn ($c) => $c->id === $categoryId || $c->children->contains('id', $categoryId)),
            default => $this->products->contains('id', $productId),
        };
    }

    /** "Buy 1, get 1 free", "20% off", "3 for $10.00". Without prices the amount stays out of it. */
    public function label(bool $withPrice = true): string
    {
        $what = match ($this->kind) {
            'buy_get' => "Buy {$this->buy_quantity}, get {$this->get_quantity} ".((float) $this->percent >= 100 ? 'free' : PriceRule::percent($this->percent).' off'),
            'bundle' => $withPrice ? "{$this->buy_quantity} for ".Money::format($this->bundle_price) : "Save when you buy {$this->buy_quantity}",
            default => PriceRule::percent($this->percent).' off',
        };

        return $what.match ($this->unit) {
            'carton' => ' (cartons)', 'single' => ' (single packs)', default => '',
        };
    }

    public function status(): string
    {
        return match (true) {
            ! $this->active => 'Off',
            $this->ends_on && $this->ends_on->isBefore(today()) => 'Ended',
            $this->starts_on && $this->starts_on->isAfter(today()) => 'Starts '.$this->starts_on->format('j M'),
            default => 'Running',
        };
    }
}
