<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PromoCode;
use App\Modules\Sales\Models\Promotion;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\PosService;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Promotions that apply by themselves, and points for what customers buy. */
class PromotionsTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private Company $shop;

    private ProductVariant $rice;

    private ProductVariant $soap;

    private CustomerProfile $profile;

    private CustomerAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->shop = $this->company('SHOP');
        $this->shop->update(['gst_registered' => true, 'prices_include_gst' => true]);
        $web = ['type' => 'stock', 'active' => true, 'web_visible' => true];
        $this->rice = $this->sku('SHOP', 'RICE', ['name' => 'Rice', 'tax_code_id' => $this->shop->taxCodes()->where('rate', 0)->value('id')] + $web, ['price' => 10]);
        $this->soap = $this->sku('SHOP', 'SOAP', ['name' => 'Soap', 'tax_code_id' => $this->shop->taxCodes()->where('rate', 10)->value('id')] + $web, ['price' => 5.5]);
        $this->stockIn($this->rice, 'WH', 100, 6);
        $this->stockIn($this->soap, 'WH', 100, 1);

        $customer = Customer::query()->create(['type' => 'individual', 'name' => 'Alex Lee', 'email' => 'alex@example.test', 'phone' => '0400 000 000']);
        $this->profile = $customer->profiles()->create(['company_id' => $this->shop->id, 'code' => 'C1', 'status' => 'active'])->fresh();
        $customer->addresses()->create(['company_id' => $this->shop->id, 'label' => 'Home', 'recipient' => 'Alex Lee', 'phone' => '0400 000 000', 'address_line' => '1 High St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112', 'is_default' => true]);
        $this->account = CustomerAccount::query()->create(['company_id' => $this->shop->id, 'customer_id' => $customer->id, 'name' => 'Alex Lee', 'email' => 'alex@example.test', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();
    }

    private function promotion(array $data, array $products = []): Promotion
    {
        $promotion = Promotion::query()->forceCreate($data + ['company_id' => $this->shop->id, 'name' => 'Deal', 'kind' => 'buy_get', 'buy_quantity' => 1, 'get_quantity' => 1, 'percent' => 100, 'scope' => $products ? 'products' : 'all']);
        $promotion->products()->sync(array_map(fn ($v) => $v->product_id, $products));

        return $promotion;
    }

    private function quote(array $items, array $more = [])
    {
        $this->flushSession()->actingAs($this->account->fresh(), 'customer');

        return $this->postJson(route('grocery.api.quote'), ['items' => array_map(fn ($i) => ['productId' => $i[0]->id, 'unit' => 'pack', 'quantity' => $i[1], 'destination' => $i[2] ?? 0], $items)] + $more)->assertOk();
    }

    private function asStaff(): void
    {
        $this->flushSession()->actingAs($this->userWith(['SHOP' => Role::Administrator]))->post(route('company.switch'), ['company_id' => $this->shop->id]);
    }

    public function test_buy_one_get_one_free(): void
    {
        $deal = $this->promotion([], [$this->rice]);

        $this->quote([[$this->rice, 1]])->assertJsonPath('totals.dealsAmount', 0)->assertJsonPath('dealHints.0.missing', 1)->assertJsonPath('dealHints.0.label', 'Buy 1, get 1 free');
        $this->quote([[$this->rice, 2]])->assertJsonPath('totals.dealsAmount', 10)->assertJsonPath('totals.grandTotal', 10)->assertJsonPath('totals.subtotal', 20)->assertJsonCount(0, 'dealHints')
            ->assertJsonPath('lines.0.deal', 'Buy 1, get 1 free');
        $this->quote([[$this->rice, 5], [$this->soap, 2]])->assertJsonPath('totals.dealsAmount', 20);
        // Split over two addresses the pair still counts.
        $this->quote([[$this->rice, 1, 0], [$this->rice, 1, 1]])->assertJsonPath('totals.dealsAmount', 10);

        $deal->update(['max_times' => 1]);
        $this->quote([[$this->rice, 6]])->assertJsonPath('totals.dealsAmount', 10)->assertJsonCount(0, 'dealHints');
        $deal->update(['max_times' => null, 'buy_quantity' => 1, 'get_quantity' => 2, 'percent' => 50]);
        $this->quote([[$this->rice, 2]])->assertJsonPath('totals.dealsAmount', 5);
        $this->quote([[$this->rice, 3]])->assertJsonPath('totals.dealsAmount', 10);

        $deal->update(['ends_on' => today()->subDay()]);
        $this->quote([[$this->rice, 3]])->assertJsonPath('totals.dealsAmount', 0);
        $this->getJson(route('grocery.api.session'))->assertJsonCount(0, 'shop.deals');
    }

    public function test_mixed_items_bundles_and_the_best_deal(): void
    {
        $mix = $this->promotion(['same_product' => false], [$this->rice, $this->soap]);
        $this->quote([[$this->rice, 1], [$this->soap, 1]])->assertJsonPath('totals.dealsAmount', 5.5)->assertJsonPath('totals.grandTotal', 10)->assertJsonPath('totals.ppnAmount', 0);
        $mix->delete();

        // 3 for $12 saves 18 on rice; the sums stay exact to the cent, GST included.
        $this->promotion(['kind' => 'bundle', 'buy_quantity' => 3, 'get_quantity' => null, 'percent' => null, 'bundle_price' => 12], [$this->soap]);
        $this->quote([[$this->soap, 4]])->assertJsonPath('totals.dealsAmount', 4.5)->assertJsonPath('totals.grandTotal', 17.5)->assertJsonPath('totals.ppnAmount', 1.59)->assertJsonPath('dealHints.0.missing', 2);

        // 60% off is better than 3 for $12.
        $this->promotion(['kind' => 'percent', 'buy_quantity' => null, 'get_quantity' => null, 'percent' => 60]);
        $this->quote([[$this->soap, 4]])->assertJsonPath('totals.dealsAmount', 13.2)->assertJsonPath('lines.0.deal', '60% off');
        $this->getJson(route('grocery.api.catalog'))->assertJsonPath('products.1.deals.0.label', '3 for $12.00')->assertJsonPath('products.1.deals.1.label', '60% off');
    }

    public function test_the_cart_shows_deals_before_signing_in(): void
    {
        $this->shop->update(['points_per_dollar' => 20, 'points_earn' => 1]);
        $this->promotion([], [$this->rice]);
        auth('customer')->logout();
        $this->flushSession();

        $this->postJson(route('grocery.api.basket'), ['items' => [['productId' => $this->rice->id, 'unit' => 'pack', 'quantity' => 3]]])->assertOk()
            ->assertJsonPath('totals.dealsAmount', 10)->assertJsonPath('totals.subtotal', 30)->assertJsonPath('earns', 20)->assertJsonPath('dealHints.0.missing', 1);
        $this->postJson(route('grocery.api.quote'), ['items' => [['productId' => $this->rice->id, 'unit' => 'pack', 'quantity' => 3]]])->assertUnauthorized();
    }

    public function test_a_promo_code_skips_items_with_a_promotion(): void
    {
        $this->promotion([], [$this->rice]);
        PromoCode::query()->forceCreate(['company_id' => $this->shop->id, 'code' => 'SAVE10', 'percent' => 10]);

        // Rice 20 − 10, soap 11 − 1.10.
        $this->quote([[$this->rice, 2], [$this->soap, 2]], ['promoCode' => 'SAVE10'])->assertJsonPath('totals.grandTotal', 19.9)->assertJsonPath('totals.dealsAmount', 10);
    }

    public function test_the_deal_follows_the_order_to_the_invoice_and_credit_note_and_earns_points_once_paid(): void
    {
        $this->shop->update(['points_per_dollar' => 20, 'points_earn' => 2, 'points_max_percent' => 100]);
        $deal = $this->promotion([], [$this->soap]);
        $this->quote([[$this->soap, 4]])->assertJsonPath('points.earns', 22);
        $address = $this->profile->customer->addresses()->value('id');
        $this->postJson(route('grocery.api.checkout'), ['items' => [['productId' => $this->soap->id, 'unit' => 'pack', 'quantity' => 4]], 'deliveryMethod' => 'delivery', 'paymentMethod' => 'bank_transfer', 'phone' => '0400 000 000',
            'destinations' => [['addressId' => $address]]])->assertOk()->assertJsonPath('order.dealsAmount', 11)->assertJsonPath('order.subtotal', 22)->assertJsonPath('order.grandTotal', 11);
        $order = SalesOrder::query()->firstOrFail();
        $this->assertSame(['Buy 1, get 1 free', '11.00', '11.00'], [$order->lines[0]->deal_label, $order->lines[0]->deal_discount, $order->total]);

        $this->asStaff();
        // Changing the order after the promotion ended keeps the deal it was sold with.
        $deal->update(['ends_on' => today()->subDay()]);
        $this->postJson(route('sales.orders.preview'), ['customer_id' => $order->customer_id, 'order_id' => $order->id, 'lines' => [['variant_id' => $this->soap->id, 'quantity' => 2]]])->assertOk()->assertJsonPath('total', 5.5);
        $this->get(route('sales.orders.show', $order))->assertOk()->assertSee('Buy 1, get 1 free');

        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => [$order->lines[0]->id => 4]])->assertSessionHasNoErrors();
        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame(['11.00', '1.00'], [$invoice->total, $invoice->gst]);
        $this->assertSame(0, Points::balance($this->profile), 'Nothing until it is paid.');

        $pay = fn ($amount) => $this->post(route('sales.payments.store'), ['customer_id' => $order->customer_id, 'paid_on' => today()->toDateString(), 'method' => 'bank_transfer', 'amount' => $amount])->assertSessionHasNoErrors();
        $pay(5);
        $this->assertSame(0, Points::balance($this->profile));
        $pay(6);
        $this->assertSame(22, Points::balance($this->profile));

        // One of four back: a quarter of the money and of the points.
        $this->post(route('sales.invoices.credit.store', $invoice), ['quantities' => [$invoice->lines[0]->id => 1]])->assertSessionHasNoErrors();
        $this->assertSame('2.75', Invoice::query()->where('type', 'credit_note')->firstOrFail()->total);
        $this->assertSame(16, Points::balance($this->profile));
        $this->get(route('sales.invoices.show', $invoice))->assertOk()->assertSee('Buy 1, get 1 free');
        $this->get(route('sales.invoices.pdf', $invoice))->assertOk();
    }

    public function test_counter_sales_get_promotions_and_points(): void
    {
        $this->shop->update(['points_per_dollar' => 20, 'points_earn' => 1]);
        $this->promotion([], [$this->rice]);
        $this->asStaff();
        $sell = fn ($customer) => app(PosService::class)->sell($this->shop->fresh(), $this->location('WH'), [['variant_id' => $this->rice->id, 'unit_id' => null, 'quantity' => 3]], [['method' => 'cash', 'amount' => 20]], $customer, auth()->user());

        $sale = $sell($this->profile->customer);
        $this->assertSame(['20.00', 0.0], [$sale['invoice']->total, $sale['change']]);
        $this->assertSame(20, Points::balance($this->profile));
        $this->get(route('pos.receipt', $sale['order']))->assertOk()->assertSee('Buy 1, get 1 free');
        $sell(null);
        $this->assertSame(20, Points::balance($this->profile));
    }

    public function test_staff_manage_promotions(): void
    {
        $this->asStaff();
        $data = ['name' => 'Rice week', 'kind' => 'buy_get', 'buy_quantity' => 2, 'get_quantity' => 1, 'percent' => 100, 'same_product' => 1, 'scope' => 'products', 'products' => [$this->rice->product_id], 'active' => 1];
        $this->get(route('settings.promotions.create'))->assertOk()->assertSee('Rice');
        $this->post(route('settings.promotions.store'), ['products' => []] + $data)->assertSessionHasErrors('products');
        $this->post(route('settings.promotions.store'), ['kind' => 'bundle', 'bundle_price' => 10, 'buy_quantity' => 1] + $data)->assertSessionHasErrors('buy_quantity');
        $this->post(route('settings.promotions.store'), ['products' => [$this->sku('FOOD', 'X')->product_id]] + $data)->assertSessionHasErrors('products.0');
        $this->post(route('settings.promotions.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('settings.promotions'));
        $promotion = Promotion::query()->firstOrFail();
        $this->get(route('settings.promotions'))->assertOk()->assertSee('Rice week')->assertSee('Buy 2, get 1 free')->assertSee('Running');

        $this->get(route('settings.promotions.edit', $promotion))->assertOk();
        $this->put(route('settings.promotions.update', $promotion), ['kind' => 'percent', 'percent' => 15, 'scope' => 'all'] + $data)->assertSessionHasNoErrors();
        $promotion->refresh();
        $this->assertSame(['15% off', null, 0], [$promotion->label(), $promotion->buy_quantity, $promotion->products()->count()]);

        $this->flushSession()->actingAs($this->userWith(['FOOD' => Role::Administrator]))->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);
        $this->get(route('settings.promotions.edit', $promotion))->assertNotFound();
        $this->asStaff();
        $this->delete(route('settings.promotions.destroy', $promotion))->assertRedirect();
        $this->assertSame(0, Promotion::query()->count());
    }
}
