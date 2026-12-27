<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerAddress;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Mail\InvoiceMail;
use App\Modules\Sales\Mail\OrderReceivedMail;
use App\Modules\Sales\Mail\PaymentReminderMail;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Store\Mail\NewProductsMail;
use App\Support\Enums\Role;
use App\Support\Mail\EmailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Orders, invoices, reminders and new products by email. */
class CustomerEmailsTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private Company $shop;

    private ProductVariant $rice;

    private Customer $customer;

    private CustomerAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->shop = $this->company('SHOP');
        $this->shop->forceFill(['gst_registered' => true, 'prices_include_gst' => true, 'delivery_fee' => 9, 'bank_account_name' => 'ANA Shop', 'bank_bsb' => '062-000', 'bank_account_number' => '12345678'])->save();
        $this->rice = $this->sku('SHOP', 'RICE', ['name' => 'Rice', 'type' => 'stock', 'active' => true, 'web_visible' => true, 'announced_at' => now(), 'tax_code_id' => $this->shop->taxCodes()->where('rate', 0)->value('id')], ['price' => 10]);
        $this->stockIn($this->rice, 'WH', 100, 6);
        $this->customer = Customer::query()->create(['type' => 'individual', 'name' => 'Alex Lee', 'contact_name' => 'Alex', 'email' => 'alex@example.test', 'phone' => '0400 000 000']);
        $this->customer->profiles()->create(['company_id' => $this->shop->id, 'code' => 'C1', 'status' => 'active']);
        $this->account = CustomerAccount::query()->create(['company_id' => $this->shop->id, 'customer_id' => $this->customer->id, 'name' => 'Alex Lee', 'email' => 'alex@example.test', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();
    }

    private function order(): SalesOrder
    {
        $address = $this->customer->hasMany(CustomerAddress::class)->create(['company_id' => $this->shop->id, 'label' => 'Home', 'recipient' => 'Alex Lee', 'phone' => '0400 000 000', 'address_line' => '1 High St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112', 'is_default' => true]);
        $this->flushSession()->actingAs($this->account->fresh(), 'customer');
        $this->postJson(route('grocery.api.checkout'), ['items' => [['productId' => $this->rice->id, 'unit' => 'pack', 'quantity' => 2]], 'deliveryMethod' => 'delivery', 'paymentMethod' => 'bank_transfer', 'phone' => '0400 000 000',
            'destinations' => [['addressId' => $address->id]]])->assertOk();

        return SalesOrder::query()->latest('id')->firstOrFail();
    }

    private function asStaff(): void
    {
        $this->flushSession()->actingAs($this->userWith(['SHOP' => Role::Administrator]))->post(route('company.switch'), ['company_id' => $this->shop->id]);
    }

    private function invoice(int $dueIn, array $more = []): Invoice
    {
        $invoice = Invoice::query()->forceCreate($more + ['company_id' => $this->shop->id, 'number' => 'INV-'.uniqid(), 'type' => 'invoice', 'customer_id' => $this->customer->id, 'customer_name' => 'Alex Lee',
            'channel' => 'staff', 'invoice_date' => today()->subDays(20), 'due_date' => today()->addDays($dueIn), 'subtotal' => 50, 'gst' => 0, 'total' => 50, 'amount_paid' => 0, 'amount_credited' => 0]);

        return $invoice->fresh();
    }

    public function test_a_web_order_and_its_invoice_are_emailed(): void
    {
        Mail::fake();
        $order = $this->order();
        Mail::assertQueued(OrderReceivedMail::class, function (OrderReceivedMail $m) use ($order) {
            // As the queue worker gets it.
            $html = unserialize(serialize($m))->render();
            $this->assertStringContainsString("[Order {$order->number}]", $html);
            $this->assertStringContainsString('12345678', $html);
            $this->assertStringContainsString('$29.00', $html);

            return $m->hasTo('alex@example.test');
        });

        $this->asStaff();
        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => [$order->lines()->value('id') => 2]])->assertSessionHasNoErrors();
        $invoice = Invoice::query()->firstOrFail();
        Mail::assertQueued(InvoiceMail::class, fn (InvoiceMail $m) => $m->hasTo('alex@example.test') && str_contains(unserialize(serialize($m))->render(), $invoice->number) && count($m->attachments()) === 1);
        $this->assertNotNull($invoice->emailed_at);

        $this->post(route('sales.invoices.email', $invoice), ['email' => 'accounts@example.test'])->assertSessionHasNoErrors()->assertRedirect(route('sales.invoices.show', $invoice));
        Mail::assertQueued(InvoiceMail::class, fn (InvoiceMail $m) => $m->hasTo('accounts@example.test'));
        $this->get(route('sales.invoices.show', $invoice))->assertOk()->assertSee('Emailed');
    }

    public function test_the_message_has_a_logo_a_plain_text_version_and_the_pdf(): void
    {
        $order = $this->order();
        $sent = app('mail.manager')->mailer()->getSymfonyTransport()->messages();
        $message = $sent->last()->getOriginalMessage();
        $this->assertSame("We’ve received your order {$order->number}", $message->getSubject());
        $this->assertSame($this->shop->name, $message->getFrom()[0]->getName());
        $this->assertStringContainsString('cid:', $message->getHtmlBody());
        $this->assertStringContainsString('Hi Alex,', $message->getTextBody());
        $this->assertStringNotContainsString('<', $message->getTextBody());

        $this->asStaff();
        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => [$order->lines()->value('id') => 2]])->assertSessionHasNoErrors();
        $names = collect(app('mail.manager')->mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getAttachments())->map(fn ($a) => $a->getFilename());
        $this->assertContains('Tax invoice '.Invoice::query()->value('number').'.pdf', $names);
    }

    public function test_switched_off_emails_stay_home(): void
    {
        $this->shop->update(['email_settings' => ['off' => ['order', 'invoice', 'reminder']]]);
        $this->invoice(-5);
        Mail::fake();
        $this->order();
        $this->artisan('invoices:remind')->assertSuccessful();
        Mail::assertNothingQueued();
    }

    public function test_reminders_before_and_after_the_due_date(): void
    {
        Mail::fake();
        $soon = $this->invoice(3);
        $this->invoice(20);
        $late = $this->invoice(-1);
        $this->invoice(-30, ['amount_paid' => 50]);
        $this->invoice(-30, ['reminders_sent' => 99]);
        // Raised and due today: they have only just got it.
        $this->invoice(0, ['invoice_date' => today()]);

        $this->artisan('invoices:remind')->assertSuccessful();
        Mail::assertQueued(PaymentReminderMail::class, function (PaymentReminderMail $m) use ($soon, $late) {
            $html = unserialize(serialize($m))->render();

            return $m->hasTo('alex@example.test') && $m->invoices->pluck('id')->sort()->values()->all() === [$soon->id, $late->id] && str_contains($html, 'Payment overdue') && str_contains($html, '1 day overdue');
        });
        Mail::assertQueuedCount(1);
        $this->artisan('invoices:remind');
        Mail::assertQueuedCount(1);

        // The early one becomes overdue; the late one is repeated after a week, three times at most.
        $this->travel(4)->days();
        $this->artisan('invoices:remind');
        Mail::assertQueuedCount(2);
        $this->assertSame([1, 1], [$soon->fresh()->reminders_sent, $late->fresh()->reminders_sent]);
        foreach (range(1, 10) as $week) {
            $this->travel(7)->days();
            $this->artisan('invoices:remind');
        }
        $this->assertSame([3, 3], [$soon->fresh()->reminders_sent, $late->fresh()->reminders_sent]);
    }

    public function test_new_products_go_once_to_customers_who_agreed_and_they_can_unsubscribe(): void
    {
        Mail::fake();
        $this->sku('SHOP', 'TEA', ['name' => 'Ginger tea', 'type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 4.5]);
        $hidden = $this->sku('SHOP', 'DRAFT', ['name' => 'Draft', 'type' => 'stock', 'active' => true, 'web_visible' => false]);
        $this->artisan('store:announce-products')->assertSuccessful();
        Mail::assertNothingQueued();

        $this->flushSession()->actingAs($this->account, 'customer')->putJson(route('grocery.api.account.news'), ['news' => true])->assertOk();
        $this->getJson(route('grocery.api.session'))->assertJsonPath('customer.news', true);
        $this->assertSame('account', $this->account->fresh()->news_consent_source);
        $hidden->product->forceFill(['web_visible' => true])->save();
        $this->artisan('store:announce-products')->assertSuccessful();
        $link = null;
        Mail::assertQueued(NewProductsMail::class, function (NewProductsMail $m) use (&$link) {
            $html = unserialize(serialize($m))->render();
            $link = NewProductsMail::unsubscribeUrl($this->account);

            return $m->hasTo('alex@example.test') && str_contains($html, 'Draft') && ! str_contains($html, 'Ginger tea') && str_contains($html, '$10.00') && str_contains($html, e($link)) && $m->headers()->text['List-Unsubscribe'] === "<{$link}>";
        });
        $this->artisan('store:announce-products');
        Mail::assertQueuedCount(1);

        auth('customer')->logout();
        $this->get($link)->assertOk()->assertSee('Stop news by email?');
        $this->assertNotNull($this->account->fresh()->news_consent_at, 'Opening the link changes nothing.');
        $this->post($link)->assertOk()->assertSee('unsubscribed');
        $this->assertNull($this->account->fresh()->news_consent_at);
        $this->get(strtok($link, '?').'?signature=x')->assertForbidden();
    }

    public function test_agreeing_at_sign_up_is_a_choice(): void
    {
        $data = ['name' => 'Kim Ng', 'phone' => '0411 222 333', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'];
        $this->postJson(route('grocery.api.register'), ['email' => 'kim@example.test'] + $data)->assertOk();
        auth('customer')->logout();
        $this->postJson(route('grocery.api.register'), ['email' => 'lee@example.test', 'news' => true] + $data)->assertOk();
        $this->assertNull(CustomerAccount::query()->where('email', 'kim@example.test')->value('news_consent_at'));
        $this->assertSame('register', CustomerAccount::query()->where('email', 'lee@example.test')->whereNotNull('news_consent_at')->value('news_consent_source'));
    }

    public function test_staff_set_up_preview_and_test_emails(): void
    {
        $this->asStaff();
        $this->get(route('settings.emails'))->assertOk()->assertSee('No mail server is set up yet')->assertSee(auth()->user()->email);
        foreach (array_keys(EmailSettings::kinds($this->shop)) as $kind) {
            $this->get(route('settings.emails.preview', $kind))->assertOk()->assertSee('data:image/png', false)->assertSee($this->shop->name);
        }
        $this->get(route('settings.emails.preview', 'x'))->assertNotFound();

        $data = ['on' => ['order', 'stock'], 'staff' => 'You@example.com, warehouse@example.com', 'before' => '', 'after' => 2, 'every' => 14, 'most' => 5];
        $this->put(route('settings.emails.update'), ['staff' => 'nonsense'] + $data)->assertSessionHasErrors('staff.0');
        $this->put(route('settings.emails.update'), $data)->assertSessionHasNoErrors();
        $settings = EmailSettings::for($this->shop->fresh());
        $this->assertSame([true, false, ['you@example.com', 'warehouse@example.com'], null], [$settings->on('stock'), $settings->on('invoice'), $settings->staffRecipients(), $settings->values['before']]);

        $this->post(route('settings.emails.test'), ['kind' => 'invoice', 'to' => 'you@example.com'])->assertSessionHasNoErrors();
        $this->assertSame('Invoice INV-SAMPLE from '.$this->shop->name, app('mail.manager')->mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getSubject());

        $this->flushSession()->actingAs($this->userWith(['SHOP' => Role::Cashier]))->post(route('company.switch'), ['company_id' => $this->shop->id]);
        $this->get(route('settings.emails'))->assertForbidden();
    }
}
