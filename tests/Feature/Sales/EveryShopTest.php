<?php

namespace Tests\Feature\Sales;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Inventory\Mail\StockAlertMail;
use App\Modules\Inventory\Models\VariantLocation;
use App\Modules\Sales\Mail\InvoiceMail;
use App\Modules\Sales\Mail\OrderReceivedMail;
use App\Modules\Sales\Mail\PaymentReminderMail;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Promotion;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Points;
use App\Modules\Store\Mail\NewProductsMail;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Promotions, points, delivery and emails are the same in ANA Food, ANA Furniture and ANA Shop. */
class EveryShopTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function shops(): array
    {
        return [
            'ANA Food' => ['FOOD', 'store', 'pay_now', '#3d7b1b'],
            'ANA Furniture' => ['FURN', 'furniture', 'bank_transfer', '#8a5530'],
            'ANA Shop' => ['SHOP', 'grocery', 'bank_transfer', '#1a50b0'],
        ];
    }

    #[DataProvider('shops')]
    public function test_a_purchase_from_promotion_to_points(string $code, string $routes, string $payment, string $colour): void
    {
        Mail::fake();
        $company = $this->company($code);
        $company->update(['delivery_fee' => 12, 'free_delivery_km' => 25, 'delivery_from_suburb' => 'Hornsby', 'delivery_from_postcode' => '2077', 'points_per_dollar' => 20, 'points_earn' => 1]);
        $item = $this->sku($code, 'ITEM', ['name' => 'Item', 'type' => 'stock', 'active' => true, 'web_visible' => true, 'announced_at' => null, 'tax_code_id' => $company->taxCodes()->where('rate', 0)->value('id')], ['price' => 10]);
        $this->stockIn($item, 'WH', 20, 4);
        VariantLocation::query()->create(['company_id' => $company->id, 'variant_id' => $item->id, 'location_id' => $this->location('WH')->id, 'min_quantity' => 19]);
        Promotion::query()->forceCreate(['company_id' => $company->id, 'name' => 'Deal', 'kind' => 'buy_get', 'buy_quantity' => 1, 'get_quantity' => 1, 'percent' => 100, 'scope' => 'all']);

        $customer = Customer::query()->create(['type' => 'business', 'name' => 'Pantry', 'contact_name' => 'Alex', 'email' => 'alex@example.test', 'phone' => '0400 000 000']);
        $profile = $customer->profiles()->create(['company_id' => $company->id, 'code' => 'C1', 'status' => 'active'])->fresh();
        $address = fn (string $suburb, string $postcode) => $customer->addresses()->create(['company_id' => $company->id, 'label' => $suburb, 'recipient' => 'Alex', 'phone' => '0400 000 000', 'address_line' => '1 High St', 'suburb' => $suburb, 'state' => 'NSW', 'postcode' => $postcode])->id;
        $near = $address('Ryde', '2112');
        $far = $address('Newcastle', '2300');
        $account = CustomerAccount::query()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'name' => 'Alex', 'email' => 'alex@example.test', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();
        $account->setNews(true, 'test');

        $this->actingAs($account, 'customer');
        $cart = ['items' => [['productId' => $item->id, 'unit' => 'pack', 'quantity' => 2]], 'deliveryMethod' => 'delivery'];
        $this->postJson(route("{$routes}.api.quote"), $cart + ['places' => [['addressId' => $near]]])->assertOk()
            ->assertJsonPath('totals.dealsAmount', 10)->assertJsonPath('totals.shippingFee', 0)->assertJsonPath('totals.grandTotal', 10)->assertJsonPath('points.earns', 10);
        $this->postJson(route("{$routes}.api.quote"), $cart + ['places' => [['addressId' => $far]]])->assertJsonPath('totals.shippingFee', 12)->assertJsonPath('totals.grandTotal', 22);
        $this->postJson(route("{$routes}.api.quote"), ['deliveryMethod' => 'pickup'] + $cart)->assertJsonPath('totals.shippingFee', 0);
        $this->postJson(route("{$routes}.api.checkout"), $cart + ['paymentMethod' => $payment, 'phone' => '0400 000 000', 'destinations' => [['addressId' => $far]]])->assertOk()->assertJsonPath('order.dealsAmount', 10);
        $this->assertMailed(OrderReceivedMail::class, $colour);

        $order = SalesOrder::query()->firstOrFail();
        $this->flushSession()->actingAs($this->userWith([$code => Role::Administrator], ['email' => 'staff@example.test']))->post(route('company.switch'), ['company_id' => $company->id]);
        if ($order->status === 'pending_approval') {
            $this->post(route('sales.orders.approve', $order))->assertSessionHasNoErrors();
        }
        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => [$order->lines()->value('id') => 2]])->assertSessionHasNoErrors();
        $this->assertMailed(InvoiceMail::class, $colour);

        $invoice = Invoice::query()->firstOrFail();
        $invoice->forceFill(['due_date' => today()->subDay()])->save();
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertMailed(PaymentReminderMail::class, $colour);

        $this->assertSame(0, Points::balance($profile));
        $this->post(route('sales.payments.store'), ['customer_id' => $customer->id, 'amount' => $invoice->total, 'method' => 'bank_transfer', 'paid_on' => today()->toDateString(), 'allocations' => [$invoice->id => $invoice->total]])->assertSessionHasNoErrors();
        $this->assertSame(10, Points::balance($profile));

        $this->artisan('store:announce-products')->assertSuccessful();
        $this->assertMailed(NewProductsMail::class, $colour);
        $this->artisan('stock:check-limits')->assertSuccessful();
        Mail::assertSent(StockAlertMail::class, fn (StockAlertMail $m) => $m->hasTo('staff@example.test') && str_contains($m->render(), $colour));
    }

    public function test_the_retail_shops_start_like_ana_food(): void
    {
        $start = fn () => (require database_path('migrations/2027_01_08_000100_start_points_and_free_delivery_in_every_shop.php'))->up();
        $values = fn (string $code) => collect((array) DB::table('companies')->where('code', $code)->first())->only(['points_signup', 'points_earn', 'points_per_dollar', 'points_min_redeem', 'free_delivery_km', 'free_delivery_min_qty', 'delivery_from_postcode'])->map(fn ($v) => $v === null ? null : (float) $v)->all();
        $this->company('FOOD')->update(['points_signup' => 100, 'points_earn' => 1, 'points_per_dollar' => 20, 'points_min_redeem' => 100, 'free_delivery_km' => 25, 'free_delivery_min_qty' => 5, 'delivery_from_suburb' => 'Hornsby', 'delivery_from_postcode' => '2077']);
        $this->company('SHOP')->update(['points_signup' => 50, 'points_per_dollar' => 40, 'free_delivery_over' => 80, 'delivery_from_suburb' => 'Ryde', 'delivery_from_postcode' => '2112']);
        $start();

        $this->assertEquals(['points_signup' => 100, 'points_earn' => 1, 'points_per_dollar' => 20, 'points_min_redeem' => 100, 'free_delivery_km' => 25, 'free_delivery_min_qty' => null, 'delivery_from_postcode' => 2077], $values('FURN'));
        // What staff set stays; only the points for purchases, which are new, are filled in.
        $this->assertEquals(['points_signup' => 50, 'points_earn' => 1, 'points_per_dollar' => 40, 'points_min_redeem' => 0, 'free_delivery_km' => null, 'free_delivery_min_qty' => null, 'delivery_from_postcode' => 2112], $values('SHOP'));
    }

    /** @param  class-string<Mailable>  $mail */
    private function assertMailed(string $mail, string $colour): void
    {
        Mail::assertQueued($mail, fn (Mailable $m) => $m->hasTo('alex@example.test') && str_contains(unserialize(serialize($m))->render(), $colour));
    }
}
