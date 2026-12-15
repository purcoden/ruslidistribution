<?php

namespace Tests\Concerns;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;

/**
 * Products and stock for inventory tests. Use with BuildsTenants.
 */
trait BuildsStock
{
    protected function sku(string $company, string $sku, array $product = [], array $variant = []): ProductVariant
    {
        $c = $this->company($company);
        $p = Product::query()->forceCreate($product + ['company_id' => $c->id, 'name' => "Item {$sku}", 'tax_code_id' => $c->taxCodes()->value('id'), 'track_expiry' => false]);
        $p->units()->create(['name' => 'Pcs', 'factor' => 1, 'sort' => 0]);

        return $p->variants()->forceCreate($variant + ['company_id' => $c->id, 'sku' => $sku, 'price' => 10]);
    }

    protected function location(string $code): Location
    {
        return Location::query()->where('code', $code)->firstOrFail();
    }

    /**
     * Puts stock in through the ledger, as a receipt at the given cost.
     */
    protected function stockIn(ProductVariant $variant, string $location, float $quantity, float $cost, ?StockBatch $batch = null): void
    {
        $doc = StockAdjustment::query()->forceCreate(['company_id' => $variant->company_id, 'number' => 'T-'.uniqid(), 'location_id' => $this->location($location)->id, 'reason' => 'found', 'status' => 'posted']);
        app(StockLedger::class)->post('receipt', $doc, $doc->number, [new StockEntry($variant, $this->location($location)->id, $quantity, $batch, $cost, true)]);
    }

    protected function onHand(ProductVariant $variant, string $location): float
    {
        return (float) StockLevel::query()->where('variant_id', $variant->id)->where('location_id', $this->location($location)->id)->value('quantity');
    }
}
