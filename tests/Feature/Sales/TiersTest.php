<?php

namespace Tests\Feature\Sales;

use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Mail\TierUpMail;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PriceLevel;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** ANA Food's customer tiers: where customers start, and moving up by buying or by hand. */
class TiersTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private Company $food;

    private Customer $customer;

    private CustomerProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->food = $this->company('FOOD');
        $this->customer = Customer::query()->create(['type' => 'business', 'name' => 'Corner Cafe', 'email' => 'cafe@example.test']);
        $this->profile = $this->customer->profiles()->create(['company_id' => $this->food->id, 'code' => 'C1', 'status' => 'active', 'price_level_id' => $this->level(1)->id])->fresh();
        $this->actingAs($this->userWith(['FOOD' => Role::Administrator, 'SHOP' => Role::Administrator]))->post(route('company.switch'), ['company_id' => $this->food->id]);
    }

    private function level(int $n): PriceLevel
    {
        return PriceLevel::query()->where('company_id', $this->food->id)->where('name', "Level {$n}")->firstOrFail();
    }

    private function tiers(?float $two, ?float $three, string $by = 'orders', ?int $start = 1)
    {
        return $this->put(route('settings.price-levels.tiers'), ['starting_level_id' => $start ? $this->level($start)->id : '', 'level_up_by' => $by, 'reach_at' => [$this->level(2)->id => $two, $this->level(3)->id => $three]]);
    }

    private function invoice(float $total = 50, array $more = []): Invoice
    {
        return Invoice::query()->forceCreate($more + ['company_id' => $this->food->id, 'number' => 'INV-'.uniqid(), 'type' => 'invoice', 'customer_id' => $this->customer->id, 'customer_name' => 'Corner Cafe',
            'channel' => 'staff', 'invoice_date' => today(), 'due_date' => today(), 'subtotal' => $total, 'gst' => 0, 'total' => $total, 'amount_paid' => 0, 'amount_credited' => 0])->fresh();
    }

    private function pay(Invoice $invoice, ?float $amount = null): void
    {
        $amount ??= $invoice->balance();
        $this->post(route('sales.payments.store'), ['customer_id' => $this->customer->id, 'amount' => $amount, 'method' => 'bank_transfer', 'paid_on' => today()->toDateString(), 'allocations' => [$invoice->id => $amount]])->assertSessionHasNoErrors();
    }

    private function on(): string
    {
        return (string) $this->profile->fresh()->priceLevel?->name;
    }

    public function test_new_trade_customers_start_on_the_starting_level(): void
    {
        $trade = ['storeName' => 'Pantry', 'name' => 'Jo', 'email' => 'jo@example.test', 'phone' => '0400 333 444', 'address' => '1 High St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'];
        $this->postJson(route('store.api.register'), $trade)->assertOk();
        $this->assertSame('Level 1', CustomerProfile::query()->latest('id')->first()->priceLevel->name);

        $this->tiers(null, null, 'orders', 2)->assertSessionHasNoErrors();
        $this->postJson(route('store.api.register'), ['storeName' => 'Deli', 'email' => 'deli@example.test'] + $trade)->assertOk();
        $this->assertSame('Level 2', CustomerProfile::query()->latest('id')->first()->priceLevel->name);

        $this->tiers(null, null, 'orders', null)->assertSessionHasNoErrors();
        $this->postJson(route('store.api.register'), ['storeName' => 'Bar', 'email' => 'bar@example.test'] + $trade)->assertOk();
        $this->assertNull(CustomerProfile::query()->latest('id')->first()->price_level_id);

        // Shoppers in the retail shops have no tiers.
        $this->postJson(route('grocery.api.register'), ['name' => 'Lee', 'email' => 'lee@example.test', 'phone' => '0400 555 666', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'])->assertOk();
        $this->assertNull(CustomerProfile::query()->latest('id')->first()->price_level_id);
    }

    public function test_paid_orders_move_a_customer_up(): void
    {
        $this->tiers(2, 4)->assertSessionHasNoErrors();
        $this->pay($this->invoice());
        $this->assertSame('Level 1', $this->on());

        $second = $this->invoice();
        $this->pay($second, 20);
        $this->assertSame('Level 1', $this->on(), 'part paid doesn’t count');
        $this->pay($second->fresh());
        $this->assertSame('Level 2', $this->on());
        $this->assertStringContainsString('Moved Corner Cafe (C1) up from Level 1 to Level 2', ActivityLog::query()->where('event', ActivityEvent::CustomerPricingUpdated)->latest('id')->first()->description);

        // Credited in full: nothing was bought.
        $this->invoice(50, ['amount_credited' => 50]);
        $this->pay($this->invoice());
        $this->assertSame('Level 2', $this->on());
        $this->pay($this->invoice());
        $this->assertSame('Level 3', $this->on());
    }

    public function test_amount_paid_can_count_instead_and_levels_can_be_skipped(): void
    {
        $this->tiers(100, 500, 'spend')->assertSessionHasNoErrors();
        $this->pay($this->invoice(99.99));
        $this->assertSame('Level 1', $this->on());
        $this->pay($this->invoice(450));
        $this->assertSame('Level 3', $this->on());
    }

    public function test_a_level_given_by_hand_is_kept_and_can_be_locked(): void
    {
        $this->tiers(1, 9)->assertSessionHasNoErrors();
        $this->put(route('customers.pricing.update', $this->customer), ['price_level_id' => $this->level(3)->id, 'level_locked' => '0'])->assertSessionHasNoErrors();
        $this->pay($this->invoice());
        $this->assertSame('Level 3', $this->on(), 'never moves down');

        $this->put(route('customers.pricing.update', $this->customer), ['price_level_id' => $this->level(1)->id, 'level_locked' => '1'])->assertSessionHasNoErrors();
        $this->pay($this->invoice());
        $this->assertSame('Level 1', $this->on());
        $this->get(route('customers.show', $this->customer))->assertOk()->assertSee('Locked');
        $this->get(route('settings.price-levels.index'))->assertOk()->assertDontSee('can move up now');
    }

    public function test_settings_are_checked_and_customers_who_qualify_move_on_request(): void
    {
        $this->tiers(5, 5)->assertSessionHasErrors('reach_at.'.$this->level(3)->id);
        $this->tiers(1.5, null)->assertSessionHasErrors('reach_at.'.$this->level(2)->id);
        $this->invoice(50, ['amount_paid' => 50]);
        $without = Customer::query()->create(['type' => 'business', 'name' => 'Old Deli'])->profiles()->create(['company_id' => $this->food->id, 'code' => 'C2', 'status' => 'active']);

        $this->tiers(1, null)->assertSessionHasNoErrors();
        $this->assertSame('Level 1', $this->on(), 'saving the settings changes nobody’s prices');
        $this->get(route('settings.price-levels.index'))->assertOk()->assertSee('2 customers can move up now')->assertSee('Corner Cafe to Level 2')->assertSee('Old Deli to Level 1');
        $this->post(route('settings.price-levels.move-up'))->assertSessionHas('status', '2 customers moved up.');
        $this->assertSame('Level 2', $this->on());
        $this->assertSame('Level 1', $without->fresh()->priceLevel->name);

        $this->post(route('company.switch'), ['company_id' => $this->company('SHOP')->id]);
        $this->get(route('settings.price-levels.index'))->assertOk()->assertDontSee('Customer tiers');
        $this->put(route('settings.price-levels.tiers'), ['level_up_by' => 'orders'])->assertNotFound();
    }

    public function test_staff_without_pricing_rights_cant_change_tiers(): void
    {
        $this->flushSession()->actingAs($this->userWith(['FOOD' => Role::Warehouse]))->post(route('company.switch'), ['company_id' => $this->food->id]);
        $this->tiers(1, 2)->assertForbidden();
        $this->post(route('settings.price-levels.move-up'))->assertForbidden();
    }

    public function test_customers_get_an_email_when_they_move_up(): void
    {
        Mail::fake();
        $this->level(2)->update(['discount_percent' => 5]);
        $this->tiers(1, 3)->assertSessionHasNoErrors();
        $this->pay($this->invoice());
        Mail::assertQueued(TierUpMail::class, function (TierUpMail $m) {
            $html = unserialize(serialize($m))->render();
            $this->assertStringContainsString('moved up to <strong>Level 2</strong>', $html);
            $this->assertStringContainsString('5% off base prices', $html);

            return $m->hasTo('cafe@example.test');
        });

        // By hand: up tells them, down or unchanged doesn't.
        $by = fn (?int $n) => $this->put(route('customers.pricing.update', $this->customer), ['price_level_id' => $n ? $this->level($n)->id : '', 'level_locked' => '1'])->assertSessionHasNoErrors();
        $by(2);
        $by(1);
        Mail::assertQueuedCount(1);
        $by(3);
        Mail::assertQueuedCount(2);

        // From no level to the one everybody starts on is no news.
        $by(null);
        $by(1);
        Mail::assertQueuedCount(2);

        $this->food->fresh()->update(['email_settings' => ['off' => ['tier']]]);
        $by(3);
        Mail::assertQueuedCount(2);
    }

    public function test_only_trade_companies_have_the_tier_email(): void
    {
        $this->sku('FOOD', 'RICE', ['name' => 'Rice', 'type' => 'stock', 'active' => true], ['price' => 10]);
        $this->sku('SHOP', 'TEA', ['name' => 'Tea', 'type' => 'stock', 'active' => true], ['price' => 3]);
        $this->get(route('settings.emails'))->assertOk()->assertSee('Moved up a tier');
        $this->get(route('settings.emails.preview', 'tier'))->assertOk()->assertSee('Welcome to Level 3');
        $this->post(route('company.switch'), ['company_id' => $this->company('SHOP')->id]);
        $this->get(route('settings.emails'))->assertOk()->assertDontSee('Moved up a tier');
        $this->get(route('settings.emails.preview', 'tier'))->assertNotFound();
    }

    public function test_customers_see_how_far_the_next_level_is(): void
    {
        $this->level(2)->update(['discount_percent' => 5]);
        $this->tiers(3, null)->assertSessionHasNoErrors();
        $this->pay($this->invoice());
        $account = CustomerAccount::query()->create(['company_id' => $this->food->id, 'customer_id' => $this->customer->id, 'name' => 'Alex', 'email' => 'alex@example.test', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();
        $this->flushSession()->actingAs($account, 'customer')->getJson(route('store.api.session'))->assertOk()
            ->assertJsonPath('customer.tierLabel', 'Level 1')->assertJsonPath('customer.nextTier', ['level' => 'Level 2', 'by' => 'orders', 'have' => 1, 'need' => 3, 'percent' => 5]);
    }
}
