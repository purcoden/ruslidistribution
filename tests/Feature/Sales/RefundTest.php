<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Mail\RefundMail;
use App\Modules\Sales\Models\DeliveryNote;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\RefundRequest;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\Receivables;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Customers ask for money back; staff decide and pay. "Refundable" is only about changing one's mind. */
class RefundTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private Company $shop;

    private ProductVariant $rice;

    private ProductVariant $eggs;

    private CustomerAccount $account;

    private CustomerProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        Mail::fake();
        Storage::fake('local');
        $this->open('SHOP');
    }

    private function open(string $code): void
    {
        $this->shop = $this->company($code);
        $this->shop->forceFill(['points_per_dollar' => 20, 'points_earn' => 1, 'refund_days' => 14, 'refund_conditions' => "Unopened\n\n  With the invoice "])->save();
        $this->rice = $this->sku($code, 'RICE', ['name' => 'Rice', 'type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 10]);
        $this->eggs = $this->sku($code, 'EGGS', ['name' => 'Eggs', 'type' => 'stock', 'active' => true, 'web_visible' => true, 'refundable' => false], ['price' => 5]);
        $this->stockIn($this->rice, 'WH', 100, 1);
        $this->stockIn($this->eggs, 'WH', 100, 1);
        [$this->account, $this->profile] = $this->person($this->shop, strtolower($code).'@example.test');
    }

    /** @return array{CustomerAccount, CustomerProfile} */
    private function person(Company $company, string $email): array
    {
        $customer = Customer::query()->create(['type' => 'individual', 'name' => 'Pat Lee', 'contact_name' => 'Pat Lee', 'email' => $email]);
        $profile = $customer->profiles()->create(['company_id' => $company->id, 'code' => 'P'.$customer->id, 'status' => 'active']);

        return [CustomerAccount::query()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'name' => 'Pat Lee', 'email' => $email, 'password' => 'correct-horse-9', 'status' => 'active'])->fresh(), $profile];
    }

    private function asStaff(Role $role = Role::Administrator): void
    {
        $this->flushSession()->actingAs($this->userWith([$this->shop->code => $role]), 'web')->post(route('company.switch'), ['company_id' => $this->shop->id]);
    }

    /** 4 bags of rice and 2 boxes of eggs: $50, sent and delivered. */
    private function delivered(bool $paid = true, int $daysAgo = 1): SalesOrder
    {
        $this->asStaff();
        $this->post(route('sales.orders.store'), ['customer_id' => $this->profile->customer_id, 'lines' => [['variant_id' => $this->rice->id, 'quantity' => 4], ['variant_id' => $this->eggs->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $order = SalesOrder::query()->with('lines')->latest('id')->first();
        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => $order->lines->pluck('quantity', 'id')->map(fn ($q) => (float) $q)->all(), 'unpaid' => 1])->assertSessionHasNoErrors();
        DeliveryNote::query()->where('sales_order_id', $order->id)->update(['delivered_at' => now()->subDays($daysAgo)]);
        if ($paid) {
            $invoice = $this->invoice($order);
            $this->post(route('sales.payments.store'), ['customer_id' => $invoice->customer_id, 'paid_on' => today()->toDateString(), 'method' => 'bank_transfer', 'amount' => (float) $invoice->total, 'allocations' => [$invoice->id => (float) $invoice->total]])->assertSessionHasNoErrors();
        }

        return $order->fresh();
    }

    private function invoice(SalesOrder $order): Invoice
    {
        return Invoice::query()->where('sales_order_id', $order->id)->where('type', 'invoice')->with('lines')->sole();
    }

    private function line(SalesOrder $order, ProductVariant $variant): int
    {
        return $this->invoice($order)->lines->firstWhere('variant_id', $variant->id)->id;
    }

    private function api(string $name): string
    {
        return ['FOOD' => 'store', 'FURN' => 'furniture', 'SHOP' => 'grocery'][$this->shop->code].".api.{$name}";
    }

    /** @param  array<int, float>  $quantities */
    private function ask(SalesOrder $order, array $quantities, string $reason = 'changed_mind', array $over = []): TestResponse
    {
        return $this->actingAs($this->account, 'customer')->post(route($this->api('refunds.store'), $order->id), $over + [
            'reason' => $reason, 'quantities' => $quantities, 'details' => 'Torn bag', 'agree' => '1',
            'photos' => $reason === 'changed_mind' ? [] : [UploadedFile::fake()->image('bag.jpg', 40, 40)],
        ], ['Accept' => 'application/json']);
    }

    private function pay(RefundRequest $refund, array $quantities, array $over = []): TestResponse
    {
        $this->asStaff();

        return $this->post(route('sales.refunds.pay', $refund), $over + ['quantities' => $quantities, 'method' => 'bank_transfer', 'restock' => 0]);
    }

    /** @return array<string, array{string}> */
    public static function shops(): array
    {
        return ['ANA Food' => ['FOOD'], 'ANA Furniture' => ['FURN'], 'ANA Shop' => ['SHOP']];
    }

    #[DataProvider('shops')]
    public function test_a_customer_asks_and_gets_the_money_back(string $code): void
    {
        if ($code !== 'SHOP') {
            $this->open($code);
        }
        $order = $this->delivered();
        $rice = $this->line($order, $this->rice);
        $this->actingAs($this->account, 'customer')->getJson(route($this->api('session')))->assertOk()->assertJsonPath('shop.refunds', ['days' => 14, 'conditions' => ['Unopened', 'With the invoice'], 'photo' => true]);
        $total = (float) $this->invoice($order)->total;
        $each = (float) $this->invoice($order)->lines->firstWhere('id', $rice)->total / 4;
        $this->getJson(route($this->api('refunds'), $order->id))->assertOk()
            ->assertJsonPath('items.0.left', 4)->assertJsonPath('items.0.changeOfMind', true)->assertJsonPath('items.0.until', now()->addDays(13)->toDateString())
            ->assertJsonPath('items.1.changeOfMind', false)->assertJsonPath('requests', []);

        $this->ask($order, [$rice => 2])->assertOk()->assertJsonPath('requests.0.status', 'requested')->assertJsonPath('items.0.left', 2);
        $refund = RefundRequest::query()->sole();
        $this->assertSame("Unopened\nWith the invoice", $refund->conditions);
        Mail::assertQueued(RefundMail::class, fn ($m) => $m->hasTo(strtolower($code).'@example.test') && str_contains(unserialize(serialize($m))->render(), 'We’ve received your refund request'));

        $this->asStaff();
        $this->get(route('sales.refunds.index'))->assertOk()->assertSee($refund->number)->assertSee('To decide');
        $this->get(route('sales.refunds.show', $refund))->assertOk()->assertSee('With the invoice');
        $this->post(route('sales.refunds.approve', $refund), ['approve_note' => 'Drop it at the store'])->assertSessionHasNoErrors();
        $this->actingAs($this->account, 'customer')->getJson(route($this->api('refunds'), $order->id))->assertJsonPath('requests.0.status', 'approved')->assertJsonPath('requests.0.note', 'Drop it at the store');

        $stock = $this->onHand($this->rice, 'WH');
        $this->pay($refund, [$rice => 2], ['restock' => 1, 'location_id' => $this->location('WH')->id])->assertSessionHasNoErrors();
        $refund->refresh();
        $this->assertSame('refunded', $refund->status);
        $this->assertEqualsWithDelta($each * 2, (float) $refund->paid_back, 0.01);
        $this->assertSame($stock + 2, $this->onHand($this->rice, 'WH'));

        // The books: the invoice is settled, no credit is left behind and the order owes nothing.
        $this->assertEquals(0, $this->invoice($order)->balance());
        $this->assertEquals(0, Receivables::unallocated($this->profile));
        $this->assertEquals(0, $order->fresh()->outstanding());
        $this->assertEqualsWithDelta($total - $each * 2, (float) Payment::query()->sum('amount'), 0.01);
        $this->get(route('sales.orders.show', $order))->assertOk()->assertSee('Refunded')->assertSee($refund->number);
        $this->get(route('sales.refunds.show', $refund))->assertOk()->assertSee('Bank transfer');
        $this->get(route('sales.payments.index'))->assertOk()->assertSee($refund->number);
        Mail::assertQueued(RefundMail::class, fn ($m) => str_contains(unserialize(serialize($m))->render(), 'Paid back by bank transfer'));

        // It can't be paid or decided twice.
        $this->pay($refund, [$rice => 1])->assertSessionHasErrors('refund');
        $this->post(route('sales.refunds.decline', $refund), ['decline_note' => 'No'])->assertSessionHasErrors('refund');
    }

    public function test_a_product_that_is_not_refundable_can_still_be_claimed_when_it_is_damaged(): void
    {
        $order = $this->delivered();
        $eggs = $this->line($order, $this->eggs);
        $this->ask($order, [$eggs => 1])->assertJsonValidationErrors(['quantities' => 'can’t be sent back for a change of mind']);
        $this->ask($order, [$eggs => 1], 'damaged')->assertOk()->assertJsonPath('requests.0.reason', 'Damaged or faulty');

        // Staff see the photo; customers of the shop and other staff roles don't get a public address for it.
        $refund = RefundRequest::query()->sole();
        Storage::disk('local')->assertExists($refund->photos[0]);
        $this->asStaff();
        $this->get(route('sales.refunds.photo', [$refund, 0]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('sales.refunds.photo', [$refund, 1]))->assertNotFound();
    }

    public function test_the_days_to_change_ones_mind_run_from_delivery_and_are_those_of_the_day_of_sale(): void
    {
        $old = $this->delivered(daysAgo: 15);
        $rice = $this->line($old, $this->rice);
        $this->ask($old, [$rice => 1])->assertJsonValidationErrors(['quantities' => 'any more']);
        $this->ask($old, [$rice => 1], 'not_as_described')->assertOk();

        // Shorter rules and a product that stops being refundable count for later orders only.
        $order = $this->delivered(daysAgo: 10);
        $this->shop->forceFill(['refund_days' => 7])->save();
        $this->rice->product->update(['refundable' => false]);
        $this->ask($order, [$this->line($order, $this->rice) => 1])->assertOk();
        $this->assertNull($this->delivered()->lines()->where('variant_id', $this->rice->id)->value('refund_days'));

        $this->rice->product->update(['refundable' => true]);
        $this->shop->forceFill(['refund_days' => 0])->save();
        $this->assertNull($this->delivered()->lines()->where('variant_id', $this->rice->id)->value('refund_days'));
    }

    public function test_what_a_request_needs(): void
    {
        $order = $this->delivered();
        $rice = $this->line($order, $this->rice);
        $this->ask($order, [$rice => 5])->assertJsonValidationErrors('quantities');
        $this->ask($order, [$rice => 0])->assertJsonValidationErrors('quantities');
        $this->ask($order, [999999 => 1])->assertJsonValidationErrors('quantities');
        $this->ask($order, [$rice => 1], over: ['agree' => ''])->assertJsonValidationErrors('agree');
        $this->ask($order, [$rice => 1], 'bored')->assertJsonValidationErrors('reason');
        $this->ask($order, [$rice => 1], 'damaged', ['photos' => []])->assertJsonValidationErrors('photos');
        $this->ask($order, [$rice => 1], 'damaged', ['photos' => [UploadedFile::fake()->create('x.svg', 2, 'image/svg+xml')]])->assertJsonValidationErrors('photos.0');
        $this->ask($order, [$rice => 1], 'damaged', ['details' => ''])->assertJsonValidationErrors('details');
        $this->ask($order, [$rice => 1], 'missing', ['photos' => []])->assertOk();

        // What is asked for can't be asked for again, until the request is withdrawn. A photo of a refused request isn't kept.
        $this->ask($order, [$rice => 4], 'damaged')->assertJsonValidationErrors(['quantities' => 'only 3']);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $refund = RefundRequest::query()->sole();
        $this->deleteJson(route('grocery.api.refunds.destroy', [$order->id, $refund->id]))->assertOk()->assertJsonPath('requests.0.status', 'cancelled')->assertJsonPath('items.0.left', 4);
        $this->deleteJson(route('grocery.api.refunds.destroy', [$order->id, $refund->id]))->assertJsonValidationErrors('refund');
    }

    public function test_another_reason_is_explained_in_words_and_photos_are_at_most_5_mb(): void
    {
        $order = $this->delivered(daysAgo: 60);
        $eggs = $this->line($order, $this->eggs);
        $photo = fn (int $kb) => ['photos' => [UploadedFile::fake()->image('box.jpg', 40, 40)->size($kb)]];
        $this->ask($order, [$eggs => 1], 'other', ['details' => ' '])->assertJsonValidationErrors(['details' => 'Tell us your reason.']);
        $this->ask($order, [$eggs => 1], 'other', $photo(5121))->assertJsonValidationErrors(['photos.0' => '5 MB']);
        $this->ask($order, [$eggs => 1], 'other', ['details' => 'Ordered twice'] + $photo(5120))->assertOk()
            ->assertJsonPath('requests.0.reason', 'Other')->assertJsonPath('requests.0.details', 'Ordered twice');
        $this->ask($order, [$eggs => 1], 'other', ['details' => 'No photo', 'photos' => []])->assertOk();

        $refund = RefundRequest::query()->whereNotNull('photos')->sole();
        $this->asStaff();
        $this->get(route('sales.refunds.show', $refund))->assertOk()->assertSee('Other')->assertSee('Ordered twice');
        $this->post(route('sales.refunds.store', $order), ['reason' => 'other', 'quantities' => [$this->line($order, $this->rice) => 1]])->assertSessionHasErrors('details');
    }

    public function test_only_the_buyer_and_only_when_the_shop_takes_requests(): void
    {
        $this->getJson(route('grocery.api.refunds', 1))->assertUnauthorized();
        $order = $this->delivered();
        $rice = $this->line($order, $this->rice);

        [$other] = $this->person($this->shop, 'other@example.test');
        $this->actingAs($other, 'customer')->getJson(route('grocery.api.refunds', $order->id))->assertNotFound();
        $this->postJson(route('grocery.api.refunds.store', $order->id), ['reason' => 'missing', 'details' => 'x', 'quantities' => [$rice => 1]])->assertNotFound();

        $this->shop->forceFill(['refunds_on' => false])->save();
        $this->flushSession();
        $this->ask($order, [$rice => 1])->assertNotFound();
        $this->getJson(route('grocery.api.refunds', $order->id))->assertOk()->assertJsonPath('items', []);
        $this->getJson(route('grocery.api.session'))->assertJsonPath('shop.refunds', null);
    }

    public function test_declining_needs_a_reason_and_tells_the_customer(): void
    {
        $order = $this->delivered();
        $this->ask($order, [$this->line($order, $this->rice) => 1])->assertOk();
        $refund = RefundRequest::query()->sole();
        $this->asStaff();
        $this->post(route('sales.refunds.decline', $refund), [])->assertSessionHasErrors('decline_note');
        $this->post(route('sales.refunds.decline', $refund), ['decline_note' => 'The bag was opened'])->assertSessionHasNoErrors();
        $this->assertSame('declined', $refund->fresh()->status);
        Mail::assertQueued(RefundMail::class, fn ($m) => str_contains(unserialize(serialize($m))->render(), 'The bag was opened'));
    }

    public function test_an_unpaid_invoice_gets_smaller_and_no_money_goes_out(): void
    {
        $order = $this->delivered(paid: false);
        $rice = $this->line($order, $this->rice);
        $this->ask($order, [$rice => 1])->assertOk();
        $before = $this->invoice($order)->balance();
        $this->pay($refund = RefundRequest::query()->sole(), [$rice => 1])->assertSessionHasNoErrors();
        $refund->refresh();
        $this->assertEquals(0, (float) $refund->paid_back);
        $this->assertGreaterThan(0, (float) $refund->credited);
        $this->assertEqualsWithDelta($before - (float) $refund->credited, $this->invoice($order)->balance(), 0.001);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_the_money_can_stay_as_credit(): void
    {
        $order = $this->delivered();
        $rice = $this->line($order, $this->rice);
        $this->ask($order, [$rice => 1])->assertOk();
        $this->pay($refund = RefundRequest::query()->sole(), [$rice => 1], ['method' => 'credit'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(-(float) $refund->fresh()->credited, $this->invoice($order)->balance(), 0.001);
        $this->assertSame(1, Payment::query()->count());
        $this->assertEquals(0, (float) $refund->fresh()->paid_back);
    }

    public function test_points_earned_go_and_points_spent_come_back_in_proportion(): void
    {
        Points::settle($order = $this->delivered(), $this->profile, 0);
        $earned = Points::balance($this->profile);
        $this->assertGreaterThan(0, $earned);

        // As if 100 points ($5) had been spent, spread over the rice alone.
        $order->update(['points_used' => 100, 'points_discount' => 5]);
        Points::settle($order, $this->profile, 100);
        $rice = $this->line($order, $this->rice);
        $this->invoice($order)->lines->firstWhere('id', $rice)->update(['points_discount' => 5]);

        $this->ask($order, [$rice => 2])->assertOk();
        $this->pay(RefundRequest::query()->sole(), [$rice => 2])->assertSessionHasNoErrors();
        $back = Points::balance($this->profile) - ($earned - 100);
        $lost = $earned - (int) floor(50 - 20 + 2.5);
        $this->assertSame(50 - $lost, $back);
    }

    public function test_staff_enter_a_refund_for_a_walk_in_or_a_call(): void
    {
        $this->asStaff();
        $order = $this->delivered(daysAgo: 60);
        $rice = $this->line($order, $this->rice);
        $this->get(route('sales.refunds.create', $order))->assertOk()->assertSee('change of mind ended');
        $this->post(route('sales.refunds.store', $order), ['reason' => 'changed_mind', 'quantities' => [$rice => 9]])->assertSessionHasErrors('quantities');
        $this->post(route('sales.refunds.store', $order), ['reason' => 'changed_mind', 'quantities' => [$rice => 1]])->assertSessionHasNoErrors();
        $refund = RefundRequest::query()->sole();
        $this->assertSame('approved', $refund->status);
        Mail::assertNotQueued(RefundMail::class);

        // Another company's staff can't reach it, and a role without invoices can't pay it.
        $shop = $this->shop;
        $this->shop = $this->company('FOOD');
        $this->asStaff();
        $this->get(route('sales.refunds.show', $refund))->assertNotFound();
        $this->shop = $shop;
        $this->asStaff(Role::Warehouse);
        $this->post(route('sales.refunds.pay', $refund), ['quantities' => [$rice => 1], 'method' => 'cash'])->assertForbidden();
    }

    public function test_the_rules_are_set_in_the_admin_panel(): void
    {
        $this->asStaff();
        $this->get(route('settings.store'))->assertOk()->assertSee('Days to change their mind')->assertSee('1 of 2');
        $this->put(route('settings.store.refunds'), ['refunds_on' => 1, 'refund_days' => 400])->assertSessionHasErrors('refund_days');
        $this->put(route('settings.store.refunds'), ['refunds_on' => 1, 'refund_days' => 30, 'refund_conditions' => 'Tags still on'])->assertSessionHasNoErrors();
        $this->getJson(route('grocery.api.session'))->assertJsonPath('shop.refunds', ['days' => 30, 'conditions' => ['Tags still on'], 'photo' => false]);

        $fresh = ProductCategory::query()->forceCreate(['company_id' => $this->shop->id, 'name' => 'Fresh']);
        $this->rice->product->update(['category_id' => $fresh->id]);
        $this->put(route('settings.store.refundable'), ['category_id' => $fresh->id, 'refundable' => 0])->assertSessionHas('status', '1 product in Fresh is now not refundable.');
        $this->put(route('settings.store.refundable'), ['refundable' => 1])->assertSessionHas('status', '2 products are now refundable.');
        $theirs = ProductCategory::query()->forceCreate(['company_id' => $this->company('FOOD')->id, 'name' => 'Theirs']);
        $this->put(route('settings.store.refundable'), ['category_id' => $theirs->id, 'refundable' => 0])->assertSessionHasErrors('category_id');

        $this->get(route('products.edit', $this->rice->product))->assertOk()->assertSee('name="refundable"', false);
        $this->assertTrue($this->getJson(route('grocery.api.catalog'))->json('products.0.refundable'));

        $this->asStaff(Role::Warehouse);
        $this->put(route('settings.store.refunds'), ['refund_days' => 1])->assertForbidden();
        $this->put(route('settings.store.refundable'), ['refundable' => 0])->assertForbidden();
    }
}
