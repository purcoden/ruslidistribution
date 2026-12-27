<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Sales\Models\DeliveryNote;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\CreditCheck;
use App\Modules\Sales\Support\Receivables;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class FulfilmentTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $rice;

    private ProductUnit $carton;

    private Customer $customer;

    private CustomerProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $food = $this->company('FOOD');
        $food->update(['gst_registered' => true, 'prices_include_gst' => false]);
        $this->rice = $this->sku('FOOD', 'RICE', ['name' => 'Jasmine rice'], ['price' => 10]);
        $this->rice->product->update(['tax_code_id' => $food->taxCodes()->where('rate', 10)->value('id')]);
        $this->carton = $this->rice->product->units()->create(['name' => 'Carton', 'factor' => 12, 'sort' => 1]);
        $this->stockIn($this->rice, 'WH', 100, 6);

        $this->customer = Customer::query()->create(['type' => 'business', 'name' => 'Corner Cafe', 'email' => 'cafe@example.com', 'abn' => '51824753556']);
        $this->profile = $this->customer->profiles()->create(['company_id' => $food->id, 'code' => 'C00001', 'payment_term_id' => PaymentTerm::query()->where('company_id', $food->id)->where('name', '14 days')->value('id')]);
    }

    private function as(Role $role): User
    {
        $user = $this->userWith(['FOOD' => $role]);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);

        return $user;
    }

    private function order(float $qty = 24, ?int $unit = null): SalesOrder
    {
        $this->post(route('sales.orders.store'), ['customer_id' => $this->customer->id, 'lines' => [['variant_id' => $this->rice->id, 'unit_id' => $unit, 'quantity' => $qty]]])->assertRedirect();

        return SalesOrder::query()->latest('id')->firstOrFail();
    }

    private function dispatch(SalesOrder $order, float $qty)
    {
        return $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => [$order->lines()->value('id') => $qty]]);
    }

    public function test_dispatch_takes_stock_out_raises_the_invoice_and_completes_the_order(): void
    {
        $this->as(Role::Administrator);
        $order = $this->order(24);
        $this->get(route('sales.orders.dispatch', $order))->assertOk()->assertSee('RICE');

        $this->dispatch($order, 10)->assertRedirect();
        $note = DeliveryNote::query()->with('lines')->sole();
        $invoice = Invoice::query()->sole();

        $this->assertSame(90.0, $this->onHand($this->rice, 'WH'));
        $this->assertSame('confirmed', $order->fresh()->status, 'Part sent: the order stays open.');
        $this->assertSame(14.0, $order->fresh('lines')->lines->sole()->remainingBase());
        $this->assertSame(6.0, (float) $note->lines->sole()->unit_cost);
        $this->assertSame(['sale', -10.0], [StockMovement::query()->latest('id')->value('type'), (float) StockMovement::query()->latest('id')->value('quantity')]);
        $this->assertSame([100.0, 10.0, 110.0], [(float) $invoice->subtotal, (float) $invoice->gst, (float) $invoice->total]);
        $this->assertSame('FOOD-INV-'.now()->year.'-00001', $invoice->number);
        $this->assertSame(today()->addDays(14)->toDateString(), $invoice->due_date->toDateString());
        $this->assertSame($note->id, $invoice->delivery_note_id);

        // Sending more than is left is refused; the rest completes the order.
        $this->dispatch($order, 15)->assertSessionHasErrors();
        $this->assertSame(90.0, $this->onHand($this->rice, 'WH'));
        $this->dispatch($order, 14)->assertRedirect();
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(2, Invoice::query()->count());
        $this->dispatch($order, 1)->assertSessionHasErrors('order');

        $this->get(route('sales.deliveries.show', $note))->assertOk();
        $this->get(route('sales.deliveries.pdf', $note))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('sales.invoices.pdf', $invoice))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post(route('sales.deliveries.delivered', $note), ['received_by' => 'Sam'])->assertRedirect();
        $this->assertSame('delivered', $note->fresh()->status);
        $this->assertTrue(ActivityLog::query()->where('event', ActivityEvent::DeliveryDispatched)->exists());
    }

    public function test_dispatch_without_enough_stock_changes_nothing(): void
    {
        $this->as(Role::Administrator);
        $order = $this->order(150);

        $this->dispatch($order, 150)->assertSessionHasErrors('stock');
        $this->assertSame(100.0, $this->onHand($this->rice, 'WH'));
        $this->assertSame(0, DeliveryNote::query()->count());
        $this->assertSame(0, Invoice::query()->count());
        $this->assertSame(0.0, (float) $order->fresh('lines')->lines->sole()->shipped_base);
    }

    public function test_payments_allocate_oldest_first_or_as_told_and_keep_the_rest_as_credit(): void
    {
        $this->as(Role::Administrator);
        foreach ([10, 20] as $qty) {
            $this->dispatch($this->order($qty), $qty)->assertRedirect();
        }
        [$first, $second] = Invoice::query()->orderBy('id')->get()->all();
        $this->assertSame([110.0, 220.0], [(float) $first->total, (float) $second->total]);
        $this->assertSame(330.0, Receivables::owed($this->profile));

        $this->post(route('sales.payments.store'), ['customer_id' => $this->customer->id, 'paid_on' => today()->toDateString(), 'method' => 'bank_transfer', 'amount' => '150'])->assertRedirect();
        $this->assertSame([110.0, 40.0], [(float) $first->fresh()->amount_paid, (float) $second->fresh()->amount_paid]);
        $this->assertSame('Paid', $first->fresh()->statusLabel());
        $this->assertSame('Part paid', $second->fresh()->statusLabel());

        // Explicit allocation, over-allocating one invoice and the amount are refused.
        $pay = fn (array $extra) => $this->post(route('sales.payments.store'), ['customer_id' => $this->customer->id, 'paid_on' => today()->toDateString(), 'method' => 'cash'] + $extra);
        $pay(['amount' => '50', 'allocations' => [$second->id => '200']])->assertSessionHasErrors("allocations.{$second->id}");
        $pay(['amount' => '10', 'allocations' => [$second->id => '30']])->assertSessionHasErrors('amount');
        $pay(['amount' => '200', 'allocations' => [$second->id => '100']])->assertRedirect();
        $this->assertSame(140.0, (float) $second->fresh()->amount_paid);
        $this->assertSame(0.0, Receivables::owed($this->profile), 'The leftover credit covers the 80 still owing.');
        $this->assertSame(100.0, Receivables::unallocated($this->profile));
        $this->assertSame('FOOD-RC-'.now()->year.'-00002', Payment::query()->latest('id')->value('number'));
        $this->get(route('sales.payments.index'))->assertOk();
        $this->get(route('sales.payments.create', ['customer' => $this->customer->id]))->assertOk()->assertSee($second->number);
    }

    public function test_credit_note_reduces_the_invoice_and_can_restock(): void
    {
        $this->as(Role::Administrator);
        $this->dispatch($this->order(24), 24)->assertRedirect();
        $invoice = Invoice::query()->with('lines')->sole();
        $line = $invoice->lines->sole();
        $this->assertSame(76.0, $this->onHand($this->rice, 'WH'));

        $this->get(route('sales.invoices.credit', $invoice))->assertOk();
        $this->post(route('sales.invoices.credit.store', $invoice), ['quantities' => [$line->id => 30]])->assertSessionHasErrors("quantities.{$line->id}");
        $this->post(route('sales.invoices.credit.store', $invoice), ['quantities' => [$line->id => 4], 'restock' => 1, 'location_id' => $this->location('WH')->id, 'reason' => 'Damaged'])->assertRedirect();

        $note = Invoice::query()->where('type', 'credit_note')->sole();
        $this->assertSame(44.0, (float) $note->total);
        $this->assertSame('FOOD-CN-'.now()->year.'-00001', $note->number);
        $this->assertSame(44.0, (float) $invoice->fresh()->amount_credited);
        $this->assertSame(220.0, $invoice->fresh()->balance());
        $this->assertSame(80.0, $this->onHand($this->rice, 'WH'));
        $this->assertSame('sale_return', StockMovement::query()->latest('id')->value('type'));
        $this->get(route('sales.invoices.show', $invoice))->assertOk()->assertSee($note->number);
        $this->get(route('sales.invoices.pdf', $note))->assertOk();
        $this->post(route('sales.invoices.credit.store', $invoice), ['quantities' => [$line->id => 21]])->assertSessionHasErrors("quantities.{$line->id}");
    }

    public function test_overdue_invoices_feed_the_credit_check_and_aging(): void
    {
        $this->as(Role::Administrator);
        $this->dispatch($this->order(10), 10)->assertRedirect();
        Invoice::query()->update(['due_date' => today()->subDays(45)]);

        $this->assertSame(110.0, Receivables::overdue($this->profile));
        $check = CreditCheck::evaluate($this->profile->fresh(), $this->company('FOOD'), 10);
        $this->assertSame(['Has overdue invoices of $110.00'], $check['approval']);

        $this->get(route('sales.receivables.index'))->assertOk()->assertSee('Corner Cafe')->assertSee('31–60 days');
        $this->get(route('sales.receivables.statement', $this->customer))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('sales.invoices.index', ['status' => 'overdue']))->assertOk()->assertSee('Overdue');

        // Paying clears it.
        $this->post(route('sales.payments.store'), ['customer_id' => $this->customer->id, 'paid_on' => today()->toDateString(), 'method' => 'bank_transfer', 'amount' => '110'])->assertRedirect();
        $this->assertSame(0.0, Receivables::overdue($this->profile));
    }

    public function test_roles_and_company_isolation(): void
    {
        $this->as(Role::Administrator);
        $order = $this->order(5);
        $this->dispatch($order, 5)->assertRedirect();
        $invoice = Invoice::query()->sole();
        $note = DeliveryNote::query()->sole();

        $this->as(Role::Sales);
        $this->get(route('sales.invoices.show', $invoice))->assertOk();
        $this->get(route('sales.payments.create'))->assertForbidden();
        $this->get(route('sales.orders.dispatch', $this->order(1)))->assertForbidden();
        $this->get(route('sales.deliveries.index'))->assertForbidden();

        $this->as(Role::Warehouse);
        $this->get(route('sales.deliveries.index'))->assertOk();
        $this->get(route('sales.invoices.index'))->assertForbidden();
        $this->post(route('sales.deliveries.delivered', $note), ['received_by' => 'x'])->assertRedirect();

        $this->as(Role::Finance);
        $this->get(route('sales.receivables.index'))->assertOk();
        $this->get(route('sales.payments.create', ['customer' => $this->customer->id]))->assertOk();
        $this->post(route('sales.orders.dispatch.store', $order))->assertForbidden();

        $other = Invoice::query()->forceCreate(['company_id' => $this->company('SHOP')->id, 'number' => 'SHOP-INV-1', 'invoice_date' => today(), 'due_date' => today()]);
        $this->get(route('sales.invoices.show', $other))->assertNotFound();
    }
}
