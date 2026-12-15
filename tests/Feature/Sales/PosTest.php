<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PosTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $rice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $shop = $this->company('SHOP');
        $shop->update(['gst_registered' => true, 'prices_include_gst' => true]);
        $this->rice = $this->sku('SHOP', 'RICE', ['name' => 'Jasmine rice'], ['price' => 11]);
        $this->rice->product->update(['tax_code_id' => $shop->taxCodes()->where('rate', 10)->value('id')]);
        $this->stockIn($this->rice, 'SHOP', 10, 6);
    }

    private function as(Role $role)
    {
        $user = $this->userWith(['SHOP' => $role]);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company('SHOP')->id]);

        return $user;
    }

    private function sale(array $over = [])
    {
        return $this->postJson(route('pos.store'), $over + [
            'location_id' => $this->location('SHOP')->id,
            'lines' => [['variant_id' => $this->rice->id, 'quantity' => 3]],
            'tenders' => [['method' => 'cash', 'amount' => 40]],
        ]);
    }

    public function test_cashier_sells_stock_leaves_and_invoice_is_paid(): void
    {
        $this->as(Role::Cashier);

        $res = $this->sale()->assertOk();
        $this->assertEquals(33, $res->json('total'));
        $this->assertEquals(7, $res->json('change'));
        $this->assertSame(7.0, $this->onHand($this->rice, 'SHOP'));

        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame(3.0, (float) $invoice->gst);
        $this->assertSame(0.0, $invoice->balance());
        $this->assertSame('pos', SalesOrder::query()->firstOrFail()->channel);
        $this->assertSame(33.0, (float) Payment::query()->sum('amount'));

        $this->get($res->json('receipt'))->assertOk()->assertSee('TAX INVOICE');
        $this->get(route('pos.index'))->assertOk();
    }

    public function test_underpayment_overstock_and_card_change_are_refused_and_change_nothing(): void
    {
        $this->as(Role::Cashier);

        $this->sale(['tenders' => [['method' => 'cash', 'amount' => 10]]])->assertStatus(422);
        $this->sale(['tenders' => [['method' => 'card', 'amount' => 40]]])->assertStatus(422);
        $this->sale(['lines' => [['variant_id' => $this->rice->id, 'quantity' => 50]], 'tenders' => [['method' => 'cash', 'amount' => 999]]])->assertStatus(422);

        $this->assertSame(10.0, $this->onHand($this->rice, 'SHOP'));
        $this->assertSame(0, Invoice::query()->count());
        $this->assertSame(0, SalesOrder::query()->count());
    }

    public function test_split_payment_and_client_price_is_ignored(): void
    {
        $this->as(Role::Cashier);

        $this->sale([
            'lines' => [['variant_id' => $this->rice->id, 'quantity' => 2, 'price' => 0.01]],
            'tenders' => [['method' => 'card', 'amount' => 12], ['method' => 'cash', 'amount' => 10]],
        ])->assertOk()->assertJsonPath('total', 22);

        $this->assertSame(2, Payment::query()->count());
    }

    public function test_roles_without_pos_access_are_refused(): void
    {
        $this->as(Role::Warehouse);
        $this->get(route('pos.index'))->assertForbidden();
        $this->sale()->assertForbidden();
    }
}
