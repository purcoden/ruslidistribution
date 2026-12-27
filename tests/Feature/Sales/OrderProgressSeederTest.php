<?php

namespace Tests\Feature\Sales;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\SalesOrderService;
use App\Support\Enums\Role;
use Database\Seeders\OrderProgressSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\MailFake;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class OrderProgressSeederTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    /** Company code => route names of its shop. */
    private const SHOPS = ['FOOD' => 'store', 'FURN' => 'furniture', 'SHOP' => 'grocery'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->userWith(array_fill_keys(array_keys(self::SHOPS), Role::Administrator));
        foreach (array_keys(self::SHOPS) as $code) {
            // Two products for eight orders: the seeder shares what there is.
            foreach (['A', 'B'] as $i => $sku) {
                $this->stockIn($this->sku($code, "{$code}-{$sku}", ['type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 20]), 'WH', 8 + $i, 6);
            }
        }
        $this->app['env'] = 'local';
    }

    public function test_every_shop_gets_an_order_at_every_step(): void
    {
        config(['crm.demo_password' => 'demo-password-1']);
        Notification::fake();
        $this->seed(OrderProgressSeeder::class);

        $this->app['env'] = 'testing'; // locally, forms need a token

        foreach (self::SHOPS as $code => $routes) {
            $account = CustomerAccount::query()->where('email', 'demo-'.strtolower($code).'@example.com')->sole();
            $this->postJson(route("{$routes}.api.login"), ['email' => $account->email, 'password' => 'demo-password-1'])->assertOk();
            $seen = collect($this->actingAs($account, 'customer')->getJson(route("{$routes}.api.orders"))->assertOk()->json('orders'))->pluck('progress.label', 'customerReference');
            $this->assertEquals([
                'Demo: received' => 'Received', 'Demo: preparing' => 'Preparing', 'Demo: packing' => 'Packing', 'Demo: ready to send' => 'Ready to send',
                'Demo: on the way' => 'On the way', 'Demo: delivered' => 'Delivered', 'Demo: ready to collect' => 'Ready to collect', 'Demo: collected' => 'Collected',
            ], $seen->all(), $code);
            $this->app['auth']->guard('customer')->logout();
        }
        $this->assertSame(0, Invoice::query()->open()->count(), 'Nothing is owed, so nobody is reminded.');
        Notification::assertNothingSent();
    }

    public function test_running_again_only_refills_empty_steps(): void
    {
        $this->seed(OrderProgressSeeder::class);
        $this->seed(OrderProgressSeeder::class);
        $this->assertSame(24, SalesOrder::query()->count());

        $packing = SalesOrder::query()->where('customer_reference', 'Demo: packing')->where('company_id', $this->company('SHOP')->id)->sole();
        app(SalesOrderService::class)->progress($packing, 'ready');
        $this->seed(OrderProgressSeeder::class);
        $this->assertSame(25, SalesOrder::query()->count());

        // Finished orders leave My Account after a day; the seeder brings fresh ones.
        $this->travel(1)->days();
        $this->seed(OrderProgressSeeder::class);
        $this->assertSame(31, SalesOrder::query()->count());
        $this->assertNotInstanceOf(MailFake::class, Mail::getFacadeRoot(), 'Mail works again afterwards.');
    }

    public function test_orders_can_go_to_your_own_account(): void
    {
        $shop = $this->company('SHOP');
        $customer = Customer::query()->create(['type' => 'individual', 'name' => 'Sam', 'email' => 'sam@example.com']);
        $customer->profiles()->create(['company_id' => $shop->id, 'code' => 'C00001', 'status' => 'active']);
        $account = CustomerAccount::query()->create(['company_id' => $shop->id, 'customer_id' => $customer->id, 'name' => 'Sam', 'email' => 'sam@example.com', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();

        $this->artisan('demo:orders', ['email' => ['nobody@example.com', 'sam@example.com']])->expectsOutputToContain('nobody@example.com');
        $this->assertSame(0, SalesOrder::query()->count());

        $this->artisan('demo:orders', ['email' => ['Sam@example.com']])->assertSuccessful();
        $this->assertSame([8, 8], [SalesOrder::query()->where('customer_id', $customer->id)->count(), SalesOrder::query()->count()]);
        $this->assertSame([$account->password, 1], [$account->fresh()->password, CustomerAccount::query()->count()]);
    }

    public function test_it_adds_nothing_outside_local_or_without_stock(): void
    {
        $this->app['env'] = 'production';
        app(OrderProgressSeeder::class)->run();
        $this->assertSame([0, 0], [SalesOrder::query()->count(), CustomerAccount::query()->count()]);

        $this->app['env'] = 'local';
        StockLevel::query()->where('company_id', $this->company('FURN')->id)->update(['quantity' => 0]);
        $this->seed(OrderProgressSeeder::class);
        $this->assertSame(16, SalesOrder::query()->count());
    }
}
