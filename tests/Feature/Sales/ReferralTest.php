<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PointEntry;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\Referrals;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Points for the people who brought a buyer in, level by level, for every paid invoice. */
class ReferralTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private Company $shop;

    private ProductVariant $rice;

    /** Ann referred Ben, Ben referred Cat, Cat referred Dan. */
    private CustomerProfile $ann;

    private CustomerProfile $ben;

    private CustomerProfile $cat;

    private CustomerProfile $dan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->shop = $this->company('SHOP');
        $this->shop->forceFill(['points_per_dollar' => 20, 'points_earn' => 1, 'referrals_on' => true, 'referral_levels' => [0.5, 0.25]])->save();
        $this->rice = $this->sku('SHOP', 'RICE', ['name' => 'Rice', 'type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 10]);
        $this->stockIn($this->rice, 'WH', 500, 1);
        $this->ann = $this->person('Ann Archer', null);
        $this->ben = $this->person('Ben Baker', $this->ann);
        $this->cat = $this->person('Cat Cole', $this->ben);
        $this->dan = $this->person('Dan Drew', $this->cat);
    }

    private function person(string $name, ?CustomerProfile $referrer, string $shop = 'SHOP'): CustomerProfile
    {
        static $n = 0;
        $n++;
        $email = "person{$n}@example.test";
        $customer = Customer::query()->create(['type' => 'individual', 'name' => $name, 'contact_name' => $name, 'email' => $email, 'phone' => '0400 000 '.str_pad((string) $n, 3, '0', STR_PAD_LEFT)]);
        $profile = $customer->profiles()->create(['company_id' => $this->company($shop)->id, 'code' => "P{$n}", 'status' => 'active']);
        CustomerAccount::query()->create(['company_id' => $profile->company_id, 'customer_id' => $customer->id, 'name' => $name, 'email' => $email, 'password' => 'correct-horse-9', 'status' => 'active']);
        if ($referrer) {
            Referrals::place($profile, $referrer);
        }

        return $profile->fresh();
    }

    private function asStaff(Role $role = Role::Administrator): void
    {
        $this->flushSession()->actingAs($this->userWith(['SHOP' => $role]))->post(route('company.switch'), ['company_id' => $this->shop->id]);
    }

    /** An order of $10 bags, sent and invoiced. */
    private function buy(CustomerProfile $who, int $bags, bool $pay = true): Invoice
    {
        $this->asStaff();
        $this->post(route('sales.orders.store'), ['customer_id' => $who->customer_id, 'lines' => [['variant_id' => $this->rice->id, 'quantity' => $bags]]])->assertSessionHasNoErrors();
        $order = SalesOrder::query()->with('lines')->latest('id')->first();
        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => $order->lines->pluck('quantity', 'id')->map(fn ($q) => (float) $q)->all(), 'unpaid' => 1])->assertSessionHasNoErrors();
        $invoice = Invoice::query()->latest('id')->first();
        $this->assertSame($order->id, $invoice->sales_order_id);
        if ($pay) {
            $this->pay($invoice);
        }

        return $invoice->fresh();
    }

    private function pay(Invoice $invoice): void
    {
        $this->post(route('sales.payments.store'), ['customer_id' => $invoice->customer_id, 'paid_on' => today()->toDateString(), 'method' => 'cash', 'amount' => (float) $invoice->total, 'allocations' => [$invoice->id => (float) $invoice->total]])->assertSessionHasNoErrors();
        $this->assertEquals(0, $invoice->fresh()->balance());
    }

    /** @param  list<int>  $points  Ann, Ben, Cat, Dan */
    private function assertPoints(array $points): void
    {
        $this->assertSame($points, array_map(Points::balance(...), [$this->ann, $this->ben, $this->cat, $this->dan]));
    }

    public function test_every_paid_order_gives_points_up_the_levels(): void
    {
        $this->assertPoints([0, 0, 0, 0]);
        $invoice = $this->buy($this->dan, 10, pay: false);
        $this->assertPoints([0, 0, 0, 0]);

        // $100: 100 points for Dan, 50 for Cat who referred him, 25 for Ben. Ann is a third level, which this shop doesn't have.
        $this->pay($invoice);
        $this->assertPoints([0, 25, 50, 100]);

        // And again with the next order, and when someone in the middle buys.
        $this->buy($this->dan, 10);
        $this->assertPoints([0, 50, 100, 200]);
        $this->buy($this->cat, 10);
        $this->assertPoints([25, 100, 200, 200]);
    }

    public function test_returned_goods_take_the_points_back_from_the_people_who_got_them(): void
    {
        $invoice = $this->buy($this->dan, 10);
        // New rates and a new referrer are for later invoices.
        $this->shop->forceFill(['referral_levels' => [1]])->save();
        Referrals::place($this->dan, $this->ann);

        $line = $invoice->lines()->first();
        $this->post(route('sales.invoices.credit.store', $invoice), ['quantities' => [$line->id => 4]])->assertSessionHasNoErrors();
        $this->assertPoints([0, 15, 30, 60]);
        $this->post(route('sales.invoices.credit.store', $invoice), ['quantities' => [$line->id => 6]])->assertSessionHasNoErrors();
        $this->assertPoints([0, 0, 0, 0]);

        $this->buy($this->dan, 10);
        $this->assertPoints([100, 0, 0, 100]);
    }

    public function test_blocked_people_and_a_shop_without_referrals_get_nothing(): void
    {
        $this->cat->update(['status' => 'blocked']);
        $this->buy($this->dan, 10);
        $this->assertPoints([0, 25, 0, 100]);

        $this->shop->forceFill(['referrals_on' => false])->save();
        $this->assertNull($this->buy($this->dan, 10)->referral_shares);
        $this->assertPoints([0, 25, 0, 200]);

        // The buyer's own points can be off while referrals are on.
        $this->cat->update(['status' => 'active']);
        $this->shop->forceFill(['referrals_on' => true, 'points_earn' => 0])->save();
        $this->buy($this->cat, 10);
        $this->assertPoints([25, 75, 0, 200]);
    }

    public function test_a_sale_at_the_till_counts_too(): void
    {
        $this->assertSame([['id' => $this->cat->id, 'level' => 1, 'rate' => 0.5], ['id' => $this->ben->id, 'level' => 2, 'rate' => 0.25]], Referrals::shares($this->shop->fresh(), $this->dan->customer_id));
        $this->assertNull(Referrals::shares($this->shop->fresh(), null));

        $this->asStaff();
        $this->postJson(route('pos.store'), ['customer_id' => $this->dan->customer_id, 'location_id' => $this->location('WH')->id, 'client_uuid' => (string) str()->uuid(),
            'lines' => [['variant_id' => $this->rice->id, 'quantity' => 10]], 'tenders' => [['method' => 'cash', 'amount' => 100]]])->assertSuccessful();
        $this->assertPoints([0, 25, 50, 100]);
    }

    public function test_people_join_with_a_code(): void
    {
        $shopper = ['name' => 'Eve Ellis', 'email' => 'eve@example.test', 'phone' => '0400 555 666', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'];
        $this->getJson(route('grocery.api.session'))->assertJsonPath('shop.referrals', [0.5, 0.25]);
        $this->postJson(route('grocery.api.register'), $shopper + ['referral' => 'NOSUCHX'])->assertJsonValidationErrors('referral');
        $this->postJson(route('grocery.api.register'), ['phone' => '+61 '.substr($this->ann->customer->phone, 1)] + $shopper + ['referral' => $this->ann->referral_code])->assertJsonValidationErrors('referral');
        // A code of another shop isn't known here.
        $this->postJson(route('grocery.api.register'), $shopper + ['referral' => $this->person('Flo', null, 'FURN')->referral_code])->assertJsonValidationErrors('referral');
        $this->assertDatabaseMissing('customers', ['email' => 'eve@example.test']);

        $this->postJson(route('grocery.api.register'), $shopper + ['referral' => ' '.mb_strtolower($this->ann->referral_code)])->assertOk();
        $eve = CustomerProfile::query()->latest('id')->first();
        $this->assertSame($this->ann->id, $eve->referred_by_id);
        $this->assertNotSame($this->ann->referral_code, $eve->referral_code);
        // Joining alone gives the referrer nothing.
        $this->assertSame(0, Points::balance($this->ann));

        // ANA Food's trade form as well.
        $food = $this->company('FOOD');
        $food->forceFill(['points_per_dollar' => 20, 'referrals_on' => true, 'referral_levels' => [1]])->save();
        $gus = $this->person('Gus', null, 'FOOD');
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->postJson(route('store.api.register'), ['storeName' => 'Pantry', 'name' => 'Jo', 'email' => 'jo@example.test', 'phone' => '0400 333 444', 'address' => '1 High St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112',
            'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9', 'referral' => $gus->referral_code])->assertOk();
        $this->assertSame($gus->id, CustomerProfile::query()->latest('id')->first()->referred_by_id);
    }

    public function test_customers_see_their_network_but_not_what_people_buy(): void
    {
        $this->buy($this->dan, 10);
        $order = SalesOrder::query()->latest('id')->first();
        $this->flushSession()->actingAs(CustomerAccount::query()->firstWhere('customer_id', $this->ben->customer_id), 'customer');

        $response = $this->getJson(route('grocery.api.account.referrals'))->assertOk()
            ->assertJsonPath('code', $this->ben->referral_code)
            ->assertJsonPath('levels', [['level' => 1, 'rate' => 0.5, 'people' => 1, 'points' => 0], ['level' => 2, 'rate' => 0.25, 'people' => 1, 'points' => 25]])
            // Cat, and Dan on Cat's branch. Not Ann, who is above Ben.
            ->assertJsonCount(2, 'members')
            ->assertJsonPath('members.0', ['id' => $this->cat->id, 'under' => null, 'level' => 1, 'name' => 'Cat C.', 'joined' => today()->toDateString(), 'bought' => false])
            ->assertJsonPath('members.1', ['id' => $this->dan->id, 'under' => $this->cat->id, 'level' => 2, 'name' => 'Dan D.', 'joined' => today()->toDateString(), 'bought' => true]);
        $this->assertStringNotContainsString('Cole', $response->content());

        $session = $this->getJson(route('grocery.api.session'))->assertJsonPath('customer.points.history.0.points', 25)
            ->assertJsonPath('customer.points.history.0.label', 'A friend’s order, level 2')->assertJsonPath('customer.points.history.0.order', null);
        $this->assertStringNotContainsString($order->number, $session->content());

        $this->shop->forceFill(['referrals_on' => false])->save();
        $this->getJson(route('grocery.api.account.referrals'))->assertNotFound();
        $this->getJson(route('grocery.api.session'))->assertJsonPath('shop.referrals', null);
    }

    public function test_staff_set_the_levels(): void
    {
        $this->asStaff();
        $url = route('settings.store.referrals');
        $this->get(route('settings.store'))->assertOk()->assertSee('Points per $1 spent')->assertSee('Level 5');
        $this->put($url, ['referrals_on' => 1])->assertSessionHasErrors('level_1');
        $this->put($url, ['referrals_on' => 1, 'level_1' => 15, 'level_2' => 5])->assertSessionHasErrors('level_1');
        $this->put($url, ['referrals_on' => 1, 'level_1' => -1])->assertSessionHasErrors('level_1');
        // An empty level in the middle gives nothing; those after it still count.
        $this->put($url, ['referrals_on' => 1, 'level_1' => 2, 'level_3' => 0.5, 'level_4' => 0])->assertSessionHasNoErrors();
        $this->assertSame([2.0, 0.0, 0.5], Referrals::rates($this->shop->fresh()));
        $this->buy($this->dan, 10);
        $this->assertPoints([50, 0, 200, 100]);

        $this->put($url, ['level_1' => 2])->assertSessionHasNoErrors();
        $this->assertFalse(Referrals::enabled($this->shop->fresh()));
        $this->assertSame([2.0], Referrals::rates($this->shop->fresh()));

        $this->shop->forceFill(['points_per_dollar' => null])->save();
        $this->put($url, ['referrals_on' => 1, 'level_1' => 1])->assertSessionHasErrors('referrals_on');
        $this->asStaff(Role::Cashier);
        $this->put($url, ['level_1' => 1])->assertForbidden();
    }

    public function test_staff_place_a_customer_under_someone(): void
    {
        $this->buy($this->dan, 10);
        $this->get(route('customers.show', $this->ben->customer_id))->assertOk()->assertSee($this->ben->referral_code)->assertSee('Cat Cole')->assertSee('Ann Archer');
        $this->get(route('customers.referrals.index'))->assertOk()->assertSee('Cat Cole')->assertDontSee('Dan Drew');

        $url = route('customers.referrer.update', $this->ann->customer_id);
        // Nobody can end up under themselves.
        foreach ([$this->ann->code, $this->dan->referral_code, 'C99999'] as $wrong) {
            $this->put($url, ['referrer' => $wrong])->assertSessionHasErrors('referrer');
        }
        $this->assertNull($this->ann->fresh()->referred_by_id);

        $eve = $this->person('Eve Ellis', null);
        $this->put($url, ['referrer' => mb_strtolower($eve->code)])->assertSessionHasNoErrors();
        $this->assertSame($eve->id, $this->ann->fresh()->referred_by_id);
        $this->put($url, ['referrer' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->ann->fresh()->referred_by_id);
        $this->assertSame(2, PointEntry::query()->whereNotNull('level')->count());

        $this->asStaff(Role::Cashier);
        $this->put($url, ['referrer' => $eve->code])->assertForbidden();
    }
}
