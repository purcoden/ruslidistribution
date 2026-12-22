<?php

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockBatch;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class OpeningStockCommandTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->userWith(['FOOD' => Role::Administrator]);
    }

    public function test_adds_cartons_to_items_without_stock_as_one_posted_opening_adjustment(): void
    {
        $pepper = $this->sku('FOOD', 'PEP', ['name' => 'Pepper', 'track_expiry' => true], ['price' => 4]);
        $pepper->product->units()->create(['name' => 'Carton', 'factor' => 10, 'sort' => 1]);
        $costed = $this->sku('FOOD', 'SALT', ['name' => 'Salt'], ['initial_cost' => 1.25]);
        $stocked = $this->sku('FOOD', 'OIL', ['name' => 'Oil']);
        $this->stockIn($stocked, 'WH', 7, 2);
        $service = $this->sku('FOOD', 'FEE', ['name' => 'Delivery', 'type' => 'service']);

        $this->artisan('stock:opening', ['--company' => 'FOOD', '--cartons' => 50])->assertSuccessful();

        $this->assertSame(500.0, $this->onHand($pepper, 'WH'), '50 cartons of 10.');
        $this->assertSame(50.0, $this->onHand($costed, 'WH'));
        $this->assertSame(7.0, $this->onHand($stocked, 'WH'), 'Items with stock are left alone.');
        $this->assertSame(0.0, $this->onHand($service, 'WH'));

        $adjustment = StockAdjustment::query()->where('reason', 'opening')->sole();
        $this->assertSame('posted', $adjustment->status);
        $this->assertCount(2, $adjustment->lines);
        $this->assertEquals(1.25, $adjustment->lines->firstWhere('variant_id', $costed->id)->unit_cost);
        $this->assertEquals(2.4, $adjustment->lines->firstWhere('variant_id', $pepper->id)->unit_cost, 'No cost: 60% of the price.');
        $this->assertNotNull(StockBatch::query()->where('variant_id', $pepper->id)->value('expiry_date'));

        // Running it again adds nothing.
        $this->artisan('stock:opening', ['--company' => 'FOOD'])->assertSuccessful();
        $this->assertSame(1, StockAdjustment::query()->where('reason', 'opening')->count());
    }

    public function test_dry_run_saves_nothing(): void
    {
        $pepper = $this->sku('FOOD', 'PEP');

        $this->artisan('stock:opening', ['--company' => 'FOOD', '--dry-run' => true])->assertSuccessful();

        $this->assertSame(0.0, $this->onHand($pepper, 'WH'));
        $this->assertSame(0, StockAdjustment::query()->count());
    }
}
