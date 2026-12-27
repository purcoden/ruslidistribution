<?php

namespace Tests\Feature\Inventory;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Jobs\CheckStockLimits;
use App\Modules\Inventory\Mail\StockAlertMail;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\VariantLocation;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Purchasing\Support\PurchaseSuggestions;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Minimum and maximum stock, and the email when stock goes past them. */
class StockLimitsTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $rice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->rice = $this->sku('SHOP', 'RICE', ['name' => 'Jasmine rice', 'type' => 'stock', 'active' => true]);
    }

    private function as(Role $role, string $company = 'SHOP'): void
    {
        $this->flushSession()->actingAs($this->userWith([$company => $role]))->post(route('company.switch'), ['company_id' => $this->company($company)->id]);
    }

    private function limits(ProductVariant $variant, ?float $min, ?float $max): VariantLocation
    {
        return VariantLocation::query()->create(['company_id' => $variant->company_id, 'variant_id' => $variant->id, 'location_id' => $this->location('WH')->id, 'min_quantity' => $min, 'max_quantity' => $max]);
    }

    private function takeOut(ProductVariant $variant, float $quantity): void
    {
        $doc = StockAdjustment::query()->forceCreate(['company_id' => $variant->company_id, 'number' => 'T-'.uniqid(), 'location_id' => $this->location('WH')->id, 'reason' => 'damaged', 'status' => 'posted']);
        app(StockLedger::class)->post('adjustment', $doc, $doc->number, [new StockEntry($variant, $this->location('WH')->id, -$quantity)]);
    }

    public function test_staff_get_one_email_per_change_for_the_worse(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);
        $this->stockIn($this->rice, 'WH', 20, 2);
        $limit = $this->limits($this->rice, 10, 50);
        Mail::fake();

        $this->takeOut($this->rice, 5);
        Mail::assertNothingSent();
        $this->takeOut($this->rice, 7);
        Mail::assertSent(StockAlertMail::class, fn (StockAlertMail $m) => $m->hasTo($admin->email) && str_contains($m->render(), 'Jasmine rice') && $m->envelope()->subject === $this->company('SHOP')->name.' stock: 1 low');
        $this->takeOut($this->rice, 1);
        Mail::assertSentCount(1);
        $this->takeOut($this->rice, 7);
        Mail::assertSentCount(2);
        $this->assertSame('out', $limit->fresh()->alerted);

        // A little came in: still low, but that is better news. Then it's over the maximum.
        $this->stockIn($this->rice, 'WH', 5, 2);
        Mail::assertSentCount(2);
        $this->stockIn($this->rice, 'WH', 60, 2);
        Mail::assertSentCount(3);
        $this->takeOut($this->rice, 30);
        $this->assertNull($limit->fresh()->alerted);
        Mail::assertSentCount(3);
    }

    public function test_the_check_waits_in_the_queue_and_follows_the_settings(): void
    {
        $shop = $this->company('SHOP');
        $other = $this->sku('SHOP', 'OIL');
        $this->limits($this->rice, 10, null);
        Queue::fake();
        $this->stockIn($other, 'WH', 5, 2);
        Queue::assertNothingPushed();
        $this->stockIn($this->rice, 'WH', 5, 2);
        Queue::assertPushed(CheckStockLimits::class, 1);

        Mail::fake();
        $shop->update(['email_settings' => ['off' => ['stock'], 'staff' => ['you@example.com']]]);
        $this->artisan('stock:check-limits')->assertSuccessful();
        Mail::assertNothingSent();
        // Switched on later, it is still reported.
        $shop->update(['email_settings' => ['off' => [], 'staff' => ['you@example.com']]]);
        $this->artisan('stock:check-limits')->assertSuccessful();
        Mail::assertSent(StockAlertMail::class, fn ($m) => $m->hasTo('you@example.com'));
    }

    public function test_limits_are_set_per_item_and_in_bulk(): void
    {
        $oil = $this->sku('SHOP', 'OIL', ['name' => 'Canola oil', 'type' => 'stock', 'active' => true]);
        $foreign = $this->sku('FOOD', 'X');
        $wh = $this->location('WH');
        $this->as(Role::Administrator);

        $this->get(route('stock.limits'))->assertOk()->assertSee('Jasmine rice')->assertSee('Canola oil')->assertDontSee('Item X');
        $this->put(route('stock.limits.update', $wh), ['limits' => [$this->rice->id => ['min' => '10', 'max' => '5']]])->assertSessionHasErrors("limits.{$this->rice->id}.max");
        $this->put(route('stock.limits.update', $wh), ['limits' => [$this->rice->id => ['min' => '10', 'max' => '50'], $oil->id => ['min' => '', 'max' => ''], $foreign->id => ['min' => '1', 'max' => '2']]])->assertSessionHasNoErrors();
        $this->assertSame([['10.000', '50.000']], VariantLocation::query()->get()->map(fn ($l) => [$l->min_quantity, $l->max_quantity])->all());

        $this->post(route('stock.limits.fill', $wh), ['min' => 4, 'max' => 20])->assertSessionHasNoErrors();
        $this->assertSame(['10.000', '4.000'], [VariantLocation::query()->where('variant_id', $this->rice->id)->value('min_quantity'), VariantLocation::query()->where('variant_id', $oil->id)->value('min_quantity')]);
        $this->assertSame(2, VariantLocation::query()->count());

        $this->put(route('stock.settings', [$oil, $wh]), ['min_quantity' => 5, 'max_quantity' => 3])->assertSessionHasErrors('max_quantity');
        $this->put(route('stock.settings', [$oil, $wh]), ['min_quantity' => '', 'max_quantity' => 3])->assertSessionHasNoErrors();
        $this->get(route('stock.card', $oil))->assertOk()->assertSee('Maximum 3');
        $this->stockIn($oil, 'WH', 8, 2);
        $this->get(route('stock.index', ['status' => 'over']))->assertOk()->assertSee('Canola oil')->assertDontSee('Jasmine rice');
        $this->get(route('stock.limits', ['status' => 'low', 'location' => $wh->id]))->assertOk()->assertSee('Jasmine rice')->assertDontSee('Canola oil');

        // Ordering tops up to the maximum.
        $this->assertSame(50.0, app(PurchaseSuggestions::class)->for($this->rice->company_id)->sole()->need);

        $this->as(Role::Cashier);
        $this->put(route('stock.limits.update', $wh), ['limits' => [$this->rice->id => ['min' => 1]]])->assertForbidden();
    }
}
