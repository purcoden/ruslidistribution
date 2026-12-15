<?php

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Inventory\Models\VariantLocation;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class StockDigestTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
    }

    public function test_purchasing_gets_a_daily_summary_of_items_below_minimum(): void
    {
        $buyer = $this->userWith(['SHOP' => Role::Purchasing]);
        $warehouse = $this->userWith(['SHOP' => Role::Warehouse]);
        $rice = $this->sku('SHOP', 'RICE', ['name' => 'Jasmine rice']);
        $oil = $this->sku('SHOP', 'OIL', ['name' => 'Canola oil']);
        $this->stockIn($oil, 'WH', 50, 2);
        VariantLocation::query()->forceCreate(['company_id' => $rice->company_id, 'variant_id' => $rice->id, 'location_id' => $this->location('WH')->id, 'min_quantity' => 10]);
        VariantLocation::query()->forceCreate(['company_id' => $oil->company_id, 'variant_id' => $oil->id, 'location_id' => $this->location('WH')->id, 'min_quantity' => 10]);

        $this->artisan('stock:low-stock-digest')->assertSuccessful();

        $note = $buyer->notifications()->sole();
        $this->assertSame('1 item below minimum · '.$this->company('SHOP')->name, $note->data['title']);
        $this->assertStringContainsString('Jasmine rice needs ordering', $note->data['body']);
        $this->assertSame(0, $warehouse->notifications()->count());
    }

    public function test_warehouse_and_purchasing_get_a_weekly_expiry_summary(): void
    {
        $buyer = $this->userWith(['FOOD' => Role::Purchasing]);
        $warehouse = $this->userWith(['FOOD' => Role::Warehouse]);
        $rice = $this->sku('FOOD', 'RICE', ['name' => 'Jasmine rice', 'track_expiry' => true]);
        $soon = StockBatch::query()->create(['company_id' => $rice->company_id, 'variant_id' => $rice->id, 'batch_number' => 'B1', 'expiry_date' => today()->addDays(10)]);
        $late = StockBatch::query()->create(['company_id' => $rice->company_id, 'variant_id' => $rice->id, 'batch_number' => 'B2', 'expiry_date' => today()->addDays(90)]);
        $this->stockIn($rice, 'WH', 5, 2, $soon);
        $this->stockIn($rice, 'WH', 5, 2, $late);

        $this->artisan('stock:expiry-digest')->assertSuccessful();

        foreach ([$buyer, $warehouse] as $user) {
            $this->assertStringStartsWith('1 batch expiring within 30 days', $user->notifications()->sole()->data['title']);
        }
    }

    public function test_nothing_is_sent_when_all_is_well(): void
    {
        $buyer = $this->userWith(['SHOP' => Role::Purchasing]);
        $this->artisan('stock:low-stock-digest')->assertSuccessful();
        $this->artisan('stock:expiry-digest')->assertSuccessful();
        $this->assertSame(0, $buyer->notifications()->count());
    }
}
