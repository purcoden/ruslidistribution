<?php

namespace Tests\Feature\Purchasing;

use App\Models\User;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\VariantLocation;
use App\Modules\Purchasing\Mail\PurchaseOrderMail;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\LandedCost;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierReturn;
use App\Modules\Purchasing\Models\SupplierVariant;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $rice;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $this->rice = $this->sku('SHOP', 'RICE');
        $this->rice->product->units()->create(['name' => 'Carton', 'factor' => 12, 'sort' => 1]);
        $this->supplier = $this->supplierFor('SHOP', 'AUD');
    }

    private function supplierFor(string $company, string $currency): Supplier
    {
        return Supplier::query()->forceCreate(['company_id' => $this->company($company)->id, 'code' => 'S'.uniqid(), 'name' => "Supplier {$currency}", 'currency' => $currency, 'country' => $currency === 'AUD' ? 'AU' : 'US', 'email' => 'orders@supplier.test']);
    }

    private function as(Role $role, string $company = 'SHOP'): User
    {
        $user = $this->userWith([$company => $role]);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company($company)->id]);

        return $user;
    }

    private function carton(): int
    {
        return $this->rice->product->units()->where('name', 'Carton')->value('id');
    }

    private function gst(): int
    {
        return $this->company('SHOP')->taxCodes()->where('rate', 10)->value('id');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function order(float $cartons, float $price, array $extra = [], ?Supplier $supplier = null): PurchaseOrder
    {
        $this->post(route('purchasing.orders.store'), $extra + [
            'supplier_id' => ($supplier ?? $this->supplier)->id, 'location_id' => $this->location('WH')->id, 'order_date' => now()->toDateString(),
            'lines' => [['variant_id' => $this->rice->id, 'unit_id' => $this->carton(), 'quantity' => $cartons, 'price' => $price, 'discount_percent' => 0, 'tax_code_id' => $this->gst(), 'supplier_sku' => 'SUP-RICE']],
        ])->assertSessionHasNoErrors();

        return PurchaseOrder::query()->latest('id')->firstOrFail();
    }

    private function receive(PurchaseOrder $order, float $cartons, array $extra = []): TestResponse
    {
        $line = $order->lines()->firstOrFail();

        return $this->post(route('purchasing.receipts.store', $order), $extra + ['received' => [$line->id => ['quantity' => $cartons]]]);
    }

    public function test_orders_under_the_limit_are_approved_on_submit_and_remember_the_price(): void
    {
        $this->as(Role::Purchasing);
        $order = $this->order(10, 24, ['submit' => 1]);

        $this->assertMatchesRegularExpression('/^SHOP-PO-\d{4}-00001$/', $order->number);
        $this->assertSame('approved', $order->status);
        $this->assertSame('240.00', $order->subtotal);
        $this->assertSame('24.00', $order->tax_total);
        $this->assertSame('264.00', $order->total);

        $known = SupplierVariant::query()->sole();
        $this->assertSame('24.0000', $known->last_price);
        $this->assertSame('SUP-RICE', $known->supplier_sku);
        $this->assertSame($this->carton(), $known->last_unit_id);
    }

    public function test_orders_over_the_limit_wait_for_an_approver(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);
        $buyer = $this->as(Role::Purchasing);
        $order = $this->order(200, 24, ['submit' => 1]);

        $this->assertSame('awaiting_approval', $order->status);
        $this->assertSame('Purchase order '.$order->number.' needs approval', $admin->notifications()->first()->data['title']);
        $this->post(route('purchasing.orders.approve', $order))->assertForbidden();
        $this->assertSame(0, SupplierVariant::query()->whereNotNull('last_price')->count());

        $this->actingAs($admin)->post(route('company.switch'), ['company_id' => $this->company('SHOP')->id]);
        $this->post(route('purchasing.orders.approve', $order))->assertRedirect();

        $this->assertSame('approved', $order->refresh()->status);
        $this->assertSame($admin->id, $order->approved_by);
        $this->assertStringContainsString('approved', $buyer->notifications()->first()->data['title']);
    }

    public function test_rejecting_sends_the_order_back_to_draft_and_changes_after_approval_need_approval_again(): void
    {
        $this->as(Role::Purchasing);
        $order = $this->order(200, 24, ['submit' => 1]);

        $this->as(Role::Administrator);
        $this->post(route('purchasing.orders.reject', $order), ['decision_note' => 'Too many'])->assertRedirect();
        $this->assertSame('draft', $order->refresh()->status);
        $this->assertSame('Too many', $order->decision_note);

        $this->post(route('purchasing.orders.submit', $order));
        $this->assertSame('approved', $order->refresh()->status);

        $this->put(route('purchasing.orders.update', $order), [
            'supplier_id' => $this->supplier->id, 'location_id' => $this->location('WH')->id, 'order_date' => now()->toDateString(),
            'lines' => [['variant_id' => $this->rice->id, 'unit_id' => $this->carton(), 'quantity' => 5, 'price' => 24, 'tax_code_id' => $this->gst()]],
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame('draft', $order->status);
        $this->assertSame(1, $order->revision);
        $this->assertNull($order->approved_by);
    }

    public function test_sending_emails_the_pdf_to_the_supplier_with_a_copy_to_the_creator(): void
    {
        Mail::fake();
        $buyer = $this->as(Role::Purchasing);
        $order = $this->order(2, 24, ['submit' => 1]);

        $this->get(route('purchasing.orders.pdf', $order))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post(route('purchasing.orders.send', $order), ['mode' => 'email', 'email' => 'orders@supplier.test', 'message' => 'Thanks'])->assertRedirect();

        Mail::assertSent(PurchaseOrderMail::class, fn ($mail) => $mail->hasTo('orders@supplier.test') && $mail->hasCc($buyer->email) && count($mail->attachments()) === 1);
        $order->refresh();
        $this->assertSame('sent', $order->status);
        $this->assertSame('orders@supplier.test', $order->sent_to);
    }

    public function test_partial_receipts_add_stock_in_base_units_and_cannot_exceed_the_order(): void
    {
        $this->as(Role::Administrator);
        $order = $this->order(3, 24, ['submit' => 1]);

        $this->as(Role::Warehouse);
        $this->receive($order, 1, ['delivery_note' => 'DN-1'])->assertRedirect();
        $this->assertSame(12.0, $this->onHand($this->rice, 'WH'));
        $this->assertSame('2.0000', $this->rice->refresh()->average_cost);
        $this->assertSame('partially_received', $order->refresh()->status);

        $this->receive($order, 3)->assertSessionHasErrors();
        $this->assertSame(12.0, $this->onHand($this->rice, 'WH'));

        $this->receive($order, 2)->assertRedirect();
        $this->assertSame(36.0, $this->onHand($this->rice, 'WH'));
        $this->assertSame('received', $order->refresh()->status);
        $this->assertSame(2, GoodsReceipt::query()->count());
    }

    public function test_purchasing_staff_without_stock_update_cannot_receive(): void
    {
        $this->as(Role::Purchasing);
        $order = $this->order(1, 24, ['submit' => 1]);

        $this->get(route('purchasing.receipts.create', $order))->assertForbidden();
        $this->receive($order, 1)->assertForbidden();
    }

    public function test_foreign_orders_are_costed_in_aud_at_the_actual_rate(): void
    {
        $usd = $this->supplierFor('SHOP', 'USD');
        $this->as(Role::Administrator);

        $this->post(route('purchasing.orders.store'), [
            'supplier_id' => $usd->id, 'location_id' => $this->location('WH')->id, 'order_date' => now()->toDateString(),
            'lines' => [['variant_id' => $this->rice->id, 'unit_id' => $this->carton(), 'quantity' => 1, 'price' => 12, 'tax_code_id' => $this->gst()]],
        ])->assertSessionHasErrors('exchange_rate');

        $order = $this->order(1, 12, ['submit' => 1, 'exchange_rate' => 0.65], $usd);
        $this->assertSame('USD', $order->currency);

        $this->receive($order, 1, ['exchange_rate' => 0.5])->assertRedirect();

        // USD 12 per carton of 12 = USD 1 each = AUD 2 at 0.50. GST is claimable, so not in cost.
        $this->assertSame('2.0000', $this->rice->refresh()->average_cost);
    }

    public function test_gst_is_part_of_cost_when_the_company_is_not_registered(): void
    {
        $this->company('SHOP')->forceFill(['gst_registered' => false])->save();
        $this->as(Role::Administrator);
        $order = $this->order(1, 24, ['submit' => 1]);
        $this->receive($order, 1);

        $this->assertSame('2.2000', $this->rice->refresh()->average_cost);
    }

    public function test_batch_tracked_items_need_an_expiry_date_when_received(): void
    {
        $this->rice->product->forceFill(['track_expiry' => true])->save();
        $this->as(Role::Administrator);
        $order = $this->order(1, 24, ['submit' => 1]);
        $line = $order->lines()->sole();

        $this->receive($order, 1)->assertSessionHasErrors("received.{$line->id}.expiry_date");
        $this->post(route('purchasing.receipts.store', $order), ['received' => [$line->id => ['quantity' => 1, 'expiry_date' => '2027-06-30']]])->assertRedirect();

        $this->assertSame(12.0, $this->onHand($this->rice, 'WH'));
        $this->assertSame('EXP-20270630', GoodsReceipt::query()->sole()->lines()->sole()->batch->batch_number);
    }

    public function test_import_costs_raise_the_average_cost_of_stock_still_on_hand(): void
    {
        $this->as(Role::Administrator);
        $order = $this->order(2, 24, ['submit' => 1]);
        $this->receive($order, 2);                  // 24 units at $2.00

        // Half of it leaves before the freight bill arrives.
        $this->post(route('stock.adjustments.store'), ['location_id' => $this->location('WH')->id, 'reason' => 'damaged', 'lines' => [['variant_id' => $this->rice->id, 'quantity' => -12]]]);

        $this->post(route('purchasing.costs.store', $order), [
            'method' => 'value', 'import_gst' => 5,
            'charges' => [['type' => 'freight', 'currency' => 'AUD', 'amount' => 30], ['type' => 'duty', 'currency' => 'USD', 'exchange_rate' => 0.5, 'amount' => 3]],
        ])->assertRedirect();

        $cost = LandedCost::query()->sole();
        $this->assertSame('36.00', $cost->total_aud);
        $this->assertSame('5.00', $cost->import_gst);
        $this->assertSame('18.00', $cost->allocations()->sole()->applied);
        $this->assertSame('18.00', $cost->allocations()->sole()->unapplied);

        // 12 on hand at $2.00 + $18 = $3.50 each.
        $this->assertSame('3.5000', $this->rice->refresh()->average_cost);
        $this->get(route('purchasing.costs.show', $cost))->assertOk()->assertSee('already left');
    }

    public function test_weight_allocation_needs_weights(): void
    {
        $this->as(Role::Administrator);
        $order = $this->order(1, 24, ['submit' => 1]);
        $this->receive($order, 1);

        $this->post(route('purchasing.costs.store', $order), ['method' => 'weight', 'charges' => [['type' => 'freight', 'currency' => 'AUD', 'amount' => 10]]])
            ->assertSessionHasErrors('method');
    }

    public function test_supplier_returns_take_stock_out_at_average_cost(): void
    {
        $this->as(Role::Administrator);
        $order = $this->order(1, 24, ['submit' => 1]);
        $this->receive($order, 1);

        $this->post(route('purchasing.returns.store'), [
            'supplier_id' => $this->supplier->id, 'location_id' => $this->location('WH')->id, 'purchase_order_id' => $order->id, 'reason' => 'damaged',
            'lines' => [['variant_id' => $this->rice->id, 'quantity' => 3]],
        ])->assertRedirect();

        $return = SupplierReturn::query()->sole();
        $this->assertSame('6.00', $return->total_value);
        $this->assertSame(9.0, $this->onHand($this->rice, 'WH'));
    }

    public function test_orders_with_receipts_can_be_closed_but_not_cancelled(): void
    {
        $this->as(Role::Administrator);
        $order = $this->order(3, 24, ['submit' => 1]);
        $this->receive($order, 1);

        $this->post(route('purchasing.orders.cancel', $order))->assertSessionHasErrors('order');
        $this->post(route('purchasing.orders.close', $order))->assertRedirect();
        $this->assertSame('closed', $order->refresh()->status);
    }

    public function test_an_item_never_ordered_is_suggested_from_the_supplier_on_its_product(): void
    {
        $this->as(Role::Administrator);
        VariantLocation::query()->forceCreate(['company_id' => $this->rice->company_id, 'variant_id' => $this->rice->id, 'location_id' => $this->location('WH')->id, 'min_quantity' => 30]);
        $this->get(route('purchasing.suggestions.index'))->assertOk()->assertSee('No supplier yet');

        $this->rice->product->update(['supplier_id' => $this->supplier->id]);
        $this->get(route('purchasing.suggestions.index'))->assertOk()->assertDontSee('No supplier yet')->assertSee($this->supplier->name);
        $this->supplier->update(['active' => false]);
        $this->get(route('purchasing.suggestions.index'))->assertOk()->assertSee('No supplier yet');
    }

    public function test_suggestions_group_items_below_minimum_and_draft_an_order(): void
    {
        $this->as(Role::Administrator);
        $this->order(1, 24, ['submit' => 1]);   // remembers the supplier, carton and price; 12 on order
        VariantLocation::query()->forceCreate(['company_id' => $this->rice->company_id, 'variant_id' => $this->rice->id, 'location_id' => $this->location('WH')->id, 'min_quantity' => 30]);

        $this->get(route('purchasing.suggestions.index'))->assertOk()->assertSee($this->supplier->name)->assertSee('18');

        $this->post(route('purchasing.suggestions.store'), ['supplier_id' => $this->supplier->id, 'location_id' => $this->location('WH')->id, 'variants' => [$this->rice->id]])
            ->assertRedirect();

        $draft = PurchaseOrder::query()->latest('id')->first();
        $line = $draft->lines()->sole();
        $this->assertSame('draft', $draft->status);
        $this->assertSame('2.000', $line->quantity);   // 18 units = 2 cartons of 12, rounded up
        $this->assertSame('24.0000', $line->price);
    }

    public function test_purchasing_pages_render(): void
    {
        $this->as(Role::Administrator);
        $order = $this->order(2, 24, ['submit' => 1]);
        $this->receive($order, 1);
        $receipt = GoodsReceipt::query()->sole();

        foreach ([
            route('purchasing.orders.index'), route('purchasing.orders.create'), route('purchasing.orders.show', $order), route('purchasing.receipts.index'),
            route('purchasing.receipts.create', $order), route('purchasing.receipts.show', $receipt), route('purchasing.costs.create', $order),
            route('purchasing.returns.index'), route('purchasing.returns.create', ['order' => $order->id]), route('purchasing.suggestions.index'),
            route('suppliers.show', $this->supplier), route('dashboard'), route('stock.card', $this->rice),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->getJson(route('purchasing.orders.items', ['q' => 'RICE', 'supplier_id' => $this->supplier->id]))
            ->assertOk()->assertJsonPath('exact', true)->assertJsonPath('items.0.last_price', 24)->assertJsonPath('items.0.unit_id', $this->carton());
    }

    public function test_orders_of_other_companies_are_hidden(): void
    {
        $this->as(Role::Administrator);
        $order = $this->order(1, 24);

        $this->as(Role::Administrator, 'FOOD');
        $this->get(route('purchasing.orders.show', $order))->assertNotFound();
        $this->get(route('purchasing.orders.edit', $order))->assertNotFound();
        $this->get(route('purchasing.orders.index'))->assertOk()->assertDontSee($order->number);
    }
}
