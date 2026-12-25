<?php

namespace Tests\Feature\Inventory;

use App\Models\User;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockTransfer;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class StockDocumentsTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $rice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $this->rice = $this->sku('SHOP', 'RICE');
        $this->stockIn($this->rice, 'WH', 20, 2.50);
    }

    private function as(Role $role, string $company = 'SHOP'): User
    {
        $user = $this->userWith([$company => $role]);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company($company)->id]);

        return $user;
    }

    private function line(float $qty, array $extra = []): array
    {
        return [['variant_id' => $this->rice->id, 'quantity' => $qty] + $extra];
    }

    public function test_transfer_moves_stock_through_transit_and_records_a_shortfall(): void
    {
        $this->as(Role::Warehouse);

        $this->post(route('stock.transfers.store'), [
            'from_location_id' => $this->location('WH')->id, 'to_location_id' => $this->location('SHOP')->id, 'lines' => $this->line(8),
        ])->assertRedirect();

        $transfer = StockTransfer::query()->sole();
        $this->assertSame('draft', $transfer->status);
        $this->assertSame(20.0, $this->onHand($this->rice, 'WH'));
        $this->assertMatchesRegularExpression('/^SHOP-TR-\d{4}-00001$/', $transfer->number);

        $this->post(route('stock.transfers.send', $transfer))->assertRedirect();
        $this->assertSame(12.0, $this->onHand($this->rice, 'WH'));
        $this->assertSame(0.0, $this->onHand($this->rice, 'SHOP'));

        $line = $transfer->lines()->sole();
        $this->post(route('stock.transfers.receive', $transfer), ['received' => [$line->id => 7]])->assertRedirect();

        $this->assertSame(7.0, $this->onHand($this->rice, 'SHOP'));
        $this->assertTrue($transfer->refresh()->load('lines')->hasDifferences());
        $this->assertSame('received', $transfer->status);
        $this->get(route('stock.transfers.show', $transfer))->assertOk()->assertSee('shortfall');
    }

    public function test_a_transfer_cannot_send_more_than_is_on_hand(): void
    {
        $this->as(Role::Warehouse);

        $this->post(route('stock.transfers.store'), [
            'from_location_id' => $this->location('WH')->id, 'to_location_id' => $this->location('SHOP')->id, 'lines' => $this->line(25), 'send_now' => 1,
        ])->assertSessionHasErrors('stock');

        $this->assertSame(20.0, $this->onHand($this->rice, 'WH'));
    }

    public function test_adjustments_over_the_limit_wait_for_approval(): void
    {
        $this->company('SHOP')->forceFill(['adjustment_approval_limit' => 10])->save();
        $this->as(Role::Warehouse);

        // $5 at $2.50 average: posts straight away.
        $this->post(route('stock.adjustments.store'), ['location_id' => $this->location('WH')->id, 'reason' => 'damaged', 'lines' => $this->line(-2)])->assertRedirect();
        $this->assertSame(18.0, $this->onHand($this->rice, 'WH'));

        // $25: waits.
        $this->post(route('stock.adjustments.store'), ['location_id' => $this->location('WH')->id, 'reason' => 'lost', 'lines' => $this->line(-10)])->assertRedirect();
        $pending = StockAdjustment::query()->where('status', 'pending')->sole();
        $this->assertSame(18.0, $this->onHand($this->rice, 'WH'));
        $this->post(route('stock.adjustments.approve', $pending))->assertForbidden();

        $this->as(Role::Administrator);
        $this->post(route('stock.adjustments.approve', $pending))->assertRedirect();
        $this->assertSame('posted', $pending->refresh()->status);
        $this->assertSame(8.0, $this->onHand($this->rice, 'WH'));
    }

    public function test_rejected_adjustments_leave_stock_alone(): void
    {
        $this->company('SHOP')->forceFill(['adjustment_approval_limit' => 1])->save();
        $this->as(Role::Warehouse);
        $this->post(route('stock.adjustments.store'), ['location_id' => $this->location('WH')->id, 'reason' => 'expired', 'lines' => $this->line(-4)]);
        $adjustment = StockAdjustment::query()->where('number', 'not like', 'T-%')->sole();

        $this->as(Role::Administrator);
        $this->post(route('stock.adjustments.reject', $adjustment), ['decision_note' => 'Recount first'])->assertRedirect();

        $this->assertSame('rejected', $adjustment->refresh()->status);
        $this->assertSame(20.0, $this->onHand($this->rice, 'WH'));
    }

    public function test_other_reason_needs_a_note(): void
    {
        $this->as(Role::Warehouse);
        $this->post(route('stock.adjustments.store'), ['location_id' => $this->location('WH')->id, 'reason' => 'other', 'lines' => $this->line(-1)])
            ->assertSessionHasErrors('note');
    }

    public function test_counts_are_blind_and_approval_sets_stock_to_the_count(): void
    {
        $noodles = $this->sku('SHOP', 'NOODLE');
        $this->stockIn($noodles, 'WH', 5, 1);
        $this->as(Role::Warehouse);

        $this->post(route('stock.counts.store'), ['location_id' => $this->location('WH')->id])->assertRedirect();
        $count = StockCount::query()->sole();

        $this->postJson(route('stock.counts.lines.store', $count), ['variant_id' => $this->rice->id, 'quantity' => 10, 'mode' => 'add'])->assertOk();
        $this->postJson(route('stock.counts.lines.store', $count), ['variant_id' => $this->rice->id, 'quantity' => 7, 'mode' => 'add'])->assertOk()->assertJsonPath('line.counted', 17);
        $this->getJson(route('stock.lookup', ['q' => 'RICE', 'location_id' => $this->location('WH')->id, 'blind' => 1]))->assertJsonPath('items.0.on_hand', null);

        $this->post(route('stock.counts.submit', $count))->assertRedirect();
        $this->get(route('stock.counts.show', $count))->assertOk()->assertDontSee('System');
        $this->post(route('stock.counts.approve', $count))->assertForbidden();

        $this->as(Role::Administrator);
        $this->get(route('stock.counts.show', $count))->assertOk()->assertSee('System')->assertSee('Not counted');
        $this->post(route('stock.counts.approve', $count))->assertRedirect();

        $this->assertSame(17.0, $this->onHand($this->rice, 'WH'));
        $this->assertSame(5.0, $this->onHand($noodles, 'WH'), 'Items not counted stay unchanged.');
        $this->assertSame('count', $count->refresh()->adjustment->reason);
    }

    public function test_opening_count_values_stock_at_initial_cost(): void
    {
        $oil = $this->sku('SHOP', 'OIL', variant: ['initial_cost' => 4]);
        $this->as(Role::Administrator);

        $this->post(route('stock.counts.store'), ['location_id' => $this->location('SHOP')->id, 'opening' => 1]);
        $count = StockCount::query()->sole();
        $this->postJson(route('stock.counts.lines.store', $count), ['variant_id' => $oil->id, 'quantity' => 12, 'mode' => 'set'])->assertOk();
        $this->post(route('stock.counts.submit', $count));
        $this->post(route('stock.counts.approve', $count));

        $this->assertSame(12.0, $this->onHand($oil, 'SHOP'));
        $this->assertSame('4.0000', $oil->refresh()->average_cost);
        $this->assertSame('opening', $count->refresh()->adjustment->reason);
    }

    public function test_lookup_finds_by_barcode_with_pack_factor(): void
    {
        $this->rice->product->units()->create(['name' => 'Carton', 'factor' => 12, 'sort' => 1]);
        $carton = $this->rice->product->units()->where('name', 'Carton')->sole();
        $this->rice->barcodes()->forceCreate(['company_id' => $this->rice->company_id, 'unit_id' => $carton->id, 'code' => '9300000000017']);
        $this->as(Role::Warehouse);

        $this->getJson(route('stock.lookup', ['q' => '9300000000017', 'location_id' => $this->location('WH')->id]))
            ->assertOk()->assertJsonPath('exact', true)->assertJsonPath('items.0.factor', 12)->assertJsonPath('items.0.on_hand', 20);
    }

    public function test_purchasing_cannot_change_stock_and_outsiders_cannot_see_documents(): void
    {
        $this->as(Role::Purchasing);
        $this->get(route('stock.index'))->assertOk();
        $this->get(route('stock.adjustments.create'))->assertForbidden();
        $this->post(route('stock.adjustments.store'), ['location_id' => $this->location('WH')->id, 'reason' => 'lost', 'lines' => $this->line(-1)])->assertForbidden();

        $this->as(Role::Warehouse);
        $this->post(route('stock.adjustments.store'), ['location_id' => $this->location('WH')->id, 'reason' => 'lost', 'lines' => $this->line(-1)]);
        $adjustment = StockAdjustment::query()->where('number', 'not like', 'T-%')->sole();

        $this->as(Role::Administrator, 'FOOD');
        $this->get(route('stock.adjustments.show', $adjustment))->assertNotFound();
        $this->get(route('stock.adjustments.index'))->assertOk()->assertDontSee($adjustment->number);
    }

    public function test_stock_screens_only_show_the_selected_company(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);
        $this->stockIn($this->sku('FOOD', 'KRUPUK'), 'WH', 5, 1);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company('SHOP')->id]);
        $this->post(route('stock.adjustments.store'), ['location_id' => $this->location('WH')->id, 'reason' => 'lost', 'lines' => $this->line(-1)]);
        $adjustment = StockAdjustment::query()->where('number', 'not like', 'T-%')->sole();
        $this->post(route('stock.transfers.store'), ['from_location_id' => $this->location('WH')->id, 'to_location_id' => $this->location('SHOP')->id, 'lines' => $this->line(1)]);
        $transfer = StockTransfer::query()->sole();
        $this->post(route('stock.counts.store'), ['location_id' => $this->location('WH')->id]);
        $count = StockCount::query()->sole();

        $this->get(route('stock.index'))->assertOk()->assertSee('RICE')->assertDontSee('KRUPUK');

        $this->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);
        // An old link with ?company= doesn't bring the other company back.
        $this->get(route('stock.index', ['company' => $this->company('SHOP')->id]))->assertOk()->assertSee('KRUPUK')->assertDontSee('RICE');
        $this->get(route('stock.adjustments.index'))->assertOk()->assertDontSee($adjustment->number);
        $this->get(route('stock.transfers.index'))->assertOk()->assertDontSee($transfer->number);
        $this->get(route('stock.counts.index'))->assertOk()->assertDontSee($count->number);
        foreach ([['stock.card', $this->rice], ['stock.adjustments.show', $adjustment], ['stock.transfers.show', $transfer], ['stock.counts.show', $count]] as [$route, $record]) {
            $this->get(route($route, $record))->assertNotFound();
        }
        $this->post(route('stock.transfers.send', $transfer))->assertNotFound();
        $this->getJson(route('stock.lookup', ['q' => 'RICE', 'company_id' => $this->company('SHOP')->id]))->assertNotFound();
    }

    public function test_stock_pages_render(): void
    {
        $this->as(Role::Administrator);

        foreach (['stock.index', 'stock.expiry', 'stock.transfers.index', 'stock.transfers.create', 'stock.adjustments.index', 'stock.adjustments.create', 'stock.counts.index', 'settings.locations.index', 'settings.locations.create', 'settings.company'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('stock.card', $this->rice))->assertOk()->assertSee('Shared warehouse');
        $this->get(route('products.show', $this->rice->product_id))->assertOk()->assertSee('Stock card');
    }

    public function test_locations_and_bins_are_managed_in_settings(): void
    {
        $this->as(Role::Administrator);
        $shop = $this->company('SHOP');

        $this->post(route('settings.locations.store'), ['name' => 'Back room', 'code' => 'back', 'type' => 'store', 'active' => 1, 'companies' => [$shop->id]])->assertRedirect();
        $location = Location::query()->where('code', 'BACK')->sole();

        $this->post(route('settings.locations.bins.store', $location), ['codes' => "a-01, a-02\nA-01"])->assertRedirect();
        $this->assertSame(['A-01', 'A-02'], $location->bins()->orderBy('code')->pluck('code')->all());

        $warehouse = $this->location('WH');
        $this->put(route('settings.locations.update', $warehouse), ['name' => $warehouse->name, 'code' => 'WH', 'type' => 'warehouse', 'active' => 0, 'companies' => $warehouse->companies()->pluck('companies.id')->all()])
            ->assertSessionHasErrors('active');
    }

    public function test_document_settings_are_saved(): void
    {
        $this->as(Role::Administrator);
        $this->put(route('settings.company.stock'), ['document_prefix' => 'ana', 'adjustment_approval_limit' => 250, 'po_approval_limit' => 8000])->assertRedirect();

        $company = $this->company('SHOP');
        $this->assertSame('ANA', $company->document_prefix);
        $this->assertSame('250.00', $company->adjustment_approval_limit);
        $this->assertSame('8000.00', $company->po_approval_limit);

        $this->put(route('settings.company.stock'), ['document_prefix' => 'A B'])->assertSessionHasErrors('document_prefix');
    }
}
