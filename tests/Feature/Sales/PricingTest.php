<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\CustomerPrice;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Support\PriceResolver;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $rice;

    private ProductUnit $each;

    private ProductUnit $carton;

    private Customer $customer;

    private CustomerProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $this->rice = $this->sku('FOOD', 'RICE', ['name' => 'Jasmine rice'], ['price' => 10]);
        $this->each = $this->rice->product->units()->where('factor', 1)->firstOrFail();
        $this->carton = $this->rice->product->units()->create(['name' => 'Carton', 'factor' => 12, 'sort' => 1]);

        $this->customer = Customer::query()->create(['type' => 'business', 'name' => 'Corner Cafe', 'email' => 'cafe@example.com']);
        $this->profile = $this->customer->profiles()->create(['company_id' => $this->company('FOOD')->id, 'code' => 'C00001']);
    }

    private function as(Role $role, string $company = 'FOOD'): User
    {
        $user = $this->userWith([$company => $role]);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company($company)->id]);

        return $user;
    }

    private function level(int $n = 1): PriceLevel
    {
        return PriceLevel::query()->where('company_id', $this->company('FOOD')->id)->where('name', "Level {$n}")->firstOrFail();
    }

    private function quote(ProductUnit $unit, ?string $on = null): array
    {
        $q = (new PriceResolver)->quote($this->rice, $unit, $this->profile->fresh(), $on ? CarbonImmutable::parse($on) : null);

        return [$q->price, $q->source];
    }

    public function test_new_companies_get_three_levels_and_default_payment_terms(): void
    {
        $food = $this->company('FOOD');

        $this->assertSame(['Level 1', 'Level 2', 'Level 3'], PriceLevel::query()->where('company_id', $food->id)->orderBy('sort')->pluck('name')->all());
        $this->assertSame('14 days', PaymentTerm::defaultFor($food->id)->name);
        $this->assertSame('approve', $food->credit_policy);
    }

    public function test_price_precedence_customer_then_level_item_then_level_discount_then_base(): void
    {
        $this->assertSame([10.0, 'base'], $this->quote($this->each));
        $this->assertSame([120.0, 'base'], $this->quote($this->carton));

        $level = $this->level();
        $level->update(['discount_percent' => 10]);
        $this->profile->update(['price_level_id' => $level->id]);
        $this->assertSame([9.0, 'level_rule'], $this->quote($this->each));
        $this->assertSame([108.0, 'level_rule'], $this->quote($this->carton));

        // An item price per base unit scales to the carton; a carton price wins for the carton.
        $level->prices()->create(['variant_id' => $this->rice->id, 'unit_id' => null, 'type' => 'fixed', 'value' => 8.5]);
        $this->assertSame([8.5, 'level'], $this->quote($this->each));
        $this->assertSame([102.0, 'level'], $this->quote($this->carton));
        $level->prices()->create(['variant_id' => $this->rice->id, 'unit_id' => $this->carton->id, 'type' => 'discount', 'value' => 20]);
        $this->assertSame([96.0, 'level'], $this->quote($this->carton));

        // A special price wins until its end date.
        $special = new CustomerPrice(['company_id' => $this->company('FOOD')->id, 'variant_id' => $this->rice->id, 'unit_id' => null, 'type' => 'fixed', 'value' => 7, 'valid_until' => '2027-01-31']);
        $special->customer_id = $this->customer->id;
        $special->save();
        $this->assertSame([7.0, 'customer'], $this->quote($this->each, '2027-01-31'));
        $this->assertSame([84.0, 'customer'], $this->quote($this->carton, '2027-01-31'));
        $this->assertSame([8.5, 'level'], $this->quote($this->each, '2027-02-01'));

        // An inactive level falls back to the base price.
        $level->update(['active' => false]);
        $this->assertSame([10.0, 'base'], $this->quote($this->each, '2027-02-01'));
    }

    public function test_due_dates_for_days_end_of_month_and_prepaid(): void
    {
        $invoice = CarbonImmutable::parse('2027-03-10 15:00');

        $this->assertSame('2027-03-24', (new PaymentTerm(['type' => 'days', 'days' => 14]))->dueDate($invoice)->toDateString());
        $this->assertSame('2027-04-30', (new PaymentTerm(['type' => 'eom', 'days' => 30]))->dueDate($invoice)->toDateString());
        $this->assertSame('2027-03-10', (new PaymentTerm(['type' => 'prepaid', 'days' => 0]))->dueDate($invoice)->toDateString());
        $this->assertSame('2027-03-01', (new PaymentTerm(['type' => 'eom', 'days' => 1]))->dueDate(CarbonImmutable::parse('2027-02-15'))->toDateString());
    }

    public function test_admin_edits_a_level_with_item_prices(): void
    {
        $this->as(Role::Administrator);
        $level = $this->level(2);

        $this->get(route('settings.price-levels.index'))->assertOk()->assertSee('Level 2');
        $this->getJson(route('pricing.items', ['q' => 'RICE']))->assertOk()->assertJsonPath('exact', true)->assertJsonPath('items.0.units.1.factor', 12);

        $this->put(route('settings.price-levels.update', $level), [
            'name' => 'Wholesale', 'discount_percent' => '5', 'active' => '1',
            'prices' => [
                ['variant_id' => $this->rice->id, 'unit_id' => '', 'type' => 'fixed', 'value' => '9.20'],
                ['variant_id' => $this->rice->id, 'unit_id' => $this->carton->id, 'type' => 'discount', 'value' => '15'],
            ],
        ])->assertRedirect(route('settings.price-levels.edit', $level));

        $level->refresh();
        $this->assertSame('Wholesale', $level->name);
        $this->assertSame(2, $level->prices()->count());
        $this->assertTrue(ActivityLog::query()->where('event', ActivityEvent::PriceLevelSaved)->exists());
        $this->get(route('settings.price-levels.edit', $level))->assertOk()->assertSee('RICE');
        $this->get(route('products.show', $this->rice->product))->assertOk()->assertSee('Prices by level')->assertSee('$102.00');

        // Two rows for the same unit, a discount over 100% and a unit of another product are refused.
        $other = $this->sku('FOOD', 'OIL', ['name' => 'Oil'], ['price' => 5]);
        $this->put(route('settings.price-levels.update', $level), [
            'name' => 'Wholesale', 'active' => '1',
            'prices' => [
                ['variant_id' => $this->rice->id, 'unit_id' => '', 'type' => 'fixed', 'value' => '9'],
                ['variant_id' => $this->rice->id, 'unit_id' => '', 'type' => 'fixed', 'value' => '8'],
                ['variant_id' => $other->id, 'unit_id' => $this->carton->id, 'type' => 'discount', 'value' => '120'],
            ],
        ])->assertSessionHasErrors(['prices.1.variant_id', 'prices.2.unit_id', 'prices.2.value']);
        $this->assertSame(2, $level->prices()->count());
    }

    public function test_levels_are_capped_and_items_of_other_companies_are_refused(): void
    {
        $this->as(Role::Administrator);
        $shopItem = $this->sku('SHOP', 'TEA', ['name' => 'Tea'], ['price' => 3]);

        $this->put(route('settings.price-levels.update', $this->level()), [
            'name' => 'Level 1', 'active' => '1',
            'prices' => [['variant_id' => $shopItem->id, 'unit_id' => '', 'type' => 'fixed', 'value' => '1']],
        ])->assertSessionHasErrors('prices.0.variant_id');

        for ($i = 0; $i < PriceLevel::MAX - 3; $i++) {
            $this->post(route('settings.price-levels.store'))->assertRedirect();
        }
        $this->post(route('settings.price-levels.store'))->assertStatus(422);
        $this->assertSame(PriceLevel::MAX, PriceLevel::query()->where('company_id', $this->company('FOOD')->id)->count());

        $shopLevel = PriceLevel::query()->where('company_id', $this->company('SHOP')->id)->firstOrFail();
        $this->get(route('settings.price-levels.edit', $shopLevel))->assertNotFound();
    }

    public function test_payment_terms_keep_one_default_that_cant_be_turned_off(): void
    {
        $this->as(Role::Administrator);
        $companyId = $this->company('FOOD')->id;

        $this->get(route('settings.payment-terms.index'))->assertOk()->assertSee('30 days EOM');
        $this->post(route('settings.payment-terms.store'), ['name' => '21 days', 'type' => 'days', 'days' => '21', 'is_default' => '1'])
            ->assertRedirect(route('settings.payment-terms.index'));
        $this->assertSame('21 days', PaymentTerm::defaultFor($companyId)->name);
        $this->assertSame(1, PaymentTerm::query()->where('company_id', $companyId)->where('is_default', true)->count());

        $default = PaymentTerm::defaultFor($companyId);
        $this->put(route('settings.payment-terms.update', $default), ['name' => '21 days', 'type' => 'days', 'days' => '21', 'is_default' => '0', 'active' => '0'])
            ->assertSessionHasErrors('active');
        $this->assertTrue($default->fresh()->is_default);

        $this->put(route('settings.payment-terms.policy'), ['credit_policy' => 'block'])->assertRedirect();
        $this->assertSame('block', $this->company('FOOD')->credit_policy);
        $this->assertTrue(ActivityLog::query()->where('event', ActivityEvent::CreditPolicyChanged)->exists());
    }

    public function test_customer_prices_and_credit_are_saved(): void
    {
        $this->as(Role::Administrator);
        $level = $this->level(3);
        $term = PaymentTerm::query()->where('company_id', $this->company('FOOD')->id)->where('name', '30 days')->firstOrFail();

        $this->get(route('customers.pricing.edit', $this->customer))->assertOk()->assertSee('Special prices');
        $this->put(route('customers.pricing.update', $this->customer), [
            'price_level_id' => $level->id, 'payment_term_id' => $term->id, 'credit_limit' => '5000', 'credit_policy' => 'warn',
            'prices' => [['variant_id' => $this->rice->id, 'unit_id' => $this->carton->id, 'type' => 'fixed', 'value' => '99', 'valid_until' => '2027-06-30']],
        ])->assertRedirect(route('customers.show', $this->customer));

        $profile = $this->profile->fresh();
        $this->assertSame([$level->id, $term->id, '5000.00', 'warn'], [$profile->price_level_id, $profile->payment_term_id, $profile->credit_limit, $profile->credit_policy]);
        $this->assertSame([99.0, 'customer'], $this->quote($this->carton, '2027-06-01'));
        $this->get(route('customers.show', $this->customer))->assertOk()->assertSee('Prices & credit', false)->assertSee('Level 3')->assertSee('$5,000.00');

        $log = ActivityLog::query()->where('event', ActivityEvent::CustomerPricingUpdated)->sole();
        $this->assertStringContainsString('price level ‘none’ → ‘Level 3’', $log->description);

        // Empty limit and policy go back to "no limit" and the company default.
        $this->put(route('customers.pricing.update', $this->customer), ['price_level_id' => '', 'payment_term_id' => '', 'credit_limit' => '', 'credit_policy' => ''])->assertRedirect();
        $profile->refresh();
        $this->assertNull($profile->credit_limit);
        $this->assertNull($profile->credit_policy);
        $this->assertSame(0, CustomerPrice::query()->count());
    }

    public function test_staff_without_pricing_rights_cant_see_or_change_prices(): void
    {
        $this->as(Role::Warehouse);

        $this->get(route('settings.price-levels.index'))->assertForbidden();
        $this->get(route('settings.payment-terms.index'))->assertForbidden();
        $this->get(route('customers.pricing.edit', $this->customer))->assertForbidden();
        $this->getJson(route('pricing.items', ['q' => 'RICE']))->assertForbidden();
        $this->get(route('products.show', $this->rice->product))->assertOk()->assertDontSee('Prices by level');
    }
}
