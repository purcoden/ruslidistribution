<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Availability;
use App\Modules\Sales\Support\DeliveryService;
use App\Modules\Sales\Support\InvoiceService;
use App\Modules\Sales\Support\OrderProgress;
use App\Modules\Sales\Support\SalesOrderService;
use App\Modules\Sales\Support\Tiers;
use App\Modules\Store\Support\Shop;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * One demo order at every step of the order progress, for each shop, so the steps and their animations can be seen in the
 * admin panel and under My Account. Local only: the orders take real stock and raise real invoices.
 *
 * They belong to one demo customer per shop, whose login is printed at the end (SEED_DEMO_PASSWORD in .env, or a random
 * password that changes each run). Running again only adds orders for steps that have none, for example after you moved
 * one along yourself or a day after the finished ones. No emails are sent.
 *
 *   php artisan db:seed --class=OrderProgressSeeder
 *   php artisan demo:orders you@example.com    puts them in your own web store account instead
 */
class OrderProgressSeeder extends Seeder
{
    /** Reference on the order => [step it stops at, how it goes out, hours since it was placed]. */
    public const ORDERS = [
        'Demo: collected' => ['done', 'pickup', 20],
        'Demo: ready to collect' => ['ready', 'pickup', 5],
        'Demo: delivered' => ['done', 'delivery', 18],
        'Demo: on the way' => ['way', 'delivery', 6],
        'Demo: ready to send' => ['ready', 'delivery', 4],
        'Demo: packing' => ['making', 'delivery', 3],
        'Demo: preparing' => ['preparing', 'delivery', 2],
        'Demo: received' => ['placed', 'delivery', 1],
    ];

    /** Hours after the order was placed, for the times under each step. */
    private const TIMES = ['making' => 1, 'ready' => 2, 'way' => 3, 'done' => 4];

    public function __construct(
        private readonly CompanyContext $context,
        private readonly SalesOrderService $orders,
        private readonly DeliveryService $deliveries,
        private readonly InvoiceService $invoices,
    ) {}

    /** @param  list<string>  $emails  web store accounts to use instead of the demo customer of their shop */
    public function run(array $emails = []): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('Demo orders are only added when APP_ENV=local: they take stock and raise invoices.');

            return;
        }

        $own = CustomerAccount::query()->whereIn('email', array_map(mb_strtolower(...), $emails))->where('status', 'active')->with('customer')->get();
        foreach (array_udiff($emails, $own->pluck('email')->all(), strcasecmp(...)) as $email) {
            $this->command?->error("{$email}: no active web store account with this email. Nothing was added.");
        }
        if ($own->count() < count($emails)) {
            return;
        }

        $mailer = Mail::getFacadeRoot();
        Mail::fake();
        try {
            $password = config('crm.demo_password') ?: Str::password(14, symbols: false);
            $logins = [];
            foreach ([Shop::FOOD, ...array_keys(Shop::RETAIL)] as $shop) {
                $company = Company::query()->where('code', Shop::companyCode($shop))->first();
                $accounts = $company ? $own->where('company_id', $company->id) : collect();
                if (! $company || ($emails && $accounts->isEmpty())) {
                    continue;
                }
                foreach ($accounts->isEmpty() ? [null] : $accounts as $account) {
                    if ($added = $this->context->using($company, fn () => $this->shop($company, $shop, $password, $account))) {
                        $logins[] = $added;
                    }
                }
            }
        } finally {
            Mail::swap($mailer);
        }

        if ($logins) {
            $this->command?->table(['Shop', 'My Account', 'Email', 'Password', 'New orders'], $logins);
        }
    }

    /** @return list<string|int>|null */
    private function shop(Company $company, string $shop, string $password, ?CustomerAccount $own): ?array
    {
        $staff = User::query()->role(Role::Administrator->value)->where('active', true)->orderBy('users.id')->first();
        if (! $staff) {
            $this->command?->warn("{$company->name}: no active administrator, skipped.");

            return null;
        }

        $account = $own ?? $this->account($company, $shop, $password);
        $missing = $this->missing($company, $account);
        $goods = $missing ? $this->goods($company, count($missing)) : collect();
        if ($goods->count() < count($missing)) {
            $this->command?->warn("{$company->name}: not enough stock in the web store. Run php artisan stock:opening --company={$company->code} --cartons=20 first, then this seeder again.");

            return null;
        }

        foreach (array_keys($missing) as $i => $reference) {
            DB::transaction(fn () => $this->order($company, $account, $staff, $reference, $goods[$i]));
        }

        return [$company->name, url(Shop::path($shop)).'#account', $account->email, $own ? '(your own)' : $password, count($missing)];
    }

    private function account(Company $company, string $shop, string $password): CustomerAccount
    {
        $email = 'demo-'.mb_strtolower($company->code).'@example.com';
        $account = CustomerAccount::query()->where('email', $email)->with('customer')->first();
        if ($account) {
            $account->update(['password' => $password, 'status' => 'active']);

            return $account;
        }

        return DB::transaction(function () use ($company, $shop, $email, $password) {
            $customer = Customer::query()->create([
                'type' => Shop::isRetail($shop) ? 'individual' : 'business', 'name' => 'Demo Customer', 'contact_name' => 'Demo Customer', 'email' => $email, 'phone' => '0400 000 000',
            ]);
            $customer->profiles()->create([
                'company_id' => $company->id, 'code' => CustomerProfile::nextCode($company->id), 'status' => 'active',
                'price_level_id' => Shop::isRetail($shop) ? null : Tiers::startingId($company), 'notes' => 'Demo customer of OrderProgressSeeder.',
            ]);
            $customer->addresses()->create([
                'company_id' => $company->id, 'label' => 'Delivery', 'recipient' => 'Demo Customer', 'phone' => '0400 000 000',
                'address_line' => '1 Example Street', 'suburb' => 'Parramatta', 'state' => 'NSW', 'postcode' => '2150', 'is_default' => true,
            ]);
            $account = CustomerAccount::query()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'name' => 'Demo Customer', 'email' => $email, 'city' => 'Parramatta, NSW', 'password' => $password, 'status' => 'active']);

            return $account->setRelation('customer', $customer);
        });
    }

    /**
     * The orders whose step nobody is at now. My Account shows finished orders for a day, so older ones don't count.
     *
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    private function missing(Company $company, CustomerAccount $account): array
    {
        $there = SalesOrder::query()->where('company_id', $company->id)->where('customer_id', $account->customer_id)
            ->whereIn('customer_reference', array_keys(self::ORDERS))->with(['lines', 'deliveryNotes', 'payments.allocations', 'invoices'])->get()
            ->filter(fn (SalesOrder $o) => (OrderProgress::of($o, $company)['current'] ?? null) === self::ORDERS[$o->customer_reference][0])
            ->reject(fn (SalesOrder $o) => $o->deliveryNotes->max('delivered_at')?->lt(now()->subDay()))
            ->pluck('customer_reference')->all();

        return array_diff_key(self::ORDERS, array_flip($there));
    }

    /**
     * One item per order that is free to send, and where it is. Different products first, then second ones of the same.
     *
     * @return Collection<int, array{variant: ProductVariant, location: Location}>
     */
    private function goods(Company $company, int $orders): Collection
    {
        $locations = Location::query()->forCompany($company->id)->get()->keyBy('id');
        $levels = StockLevel::query()->where('company_id', $company->id)->whereIn('location_id', $locations->keys())->where('quantity', '>=', 1)->orderByDesc('quantity')->get()->unique('variant_id')->keyBy('variant_id');
        $free = Availability::for($company->id, $levels->keys()->all());

        $pieces = $levels->map(fn (StockLevel $l) => (int) floor(min((float) $l->quantity, $free[$l->variant_id]['available'])))->filter(fn (int $n) => $n > 0);

        $goods = ProductVariant::query()->whereKey($pieces->keys()->all())
            ->whereHas('product', fn ($q) => $q->where('type', 'stock')->where('active', true)->where('web_visible', true))
            ->with('product')->get()
            ->sortBy([fn ($a, $b) => $b->product->featured <=> $a->product->featured, fn ($a, $b) => $a->id <=> $b->id])
            ->unique('product_id')->take($orders)
            ->map(fn (ProductVariant $v) => ['variant' => $v, 'location' => $locations[$levels[$v->id]->location_id]]);

        return collect(range(1, $orders))->flatMap(fn (int $round) => $goods->filter(fn ($g) => $pieces[$g['variant']->id] >= $round))->take($orders)->values();
    }

    /** @param  array{variant: ProductVariant, location: Location}  $goods */
    private function order(Company $company, CustomerAccount $account, User $staff, string $reference, array $goods): void
    {
        [$step, $method, $hours] = self::ORDERS[$reference];
        $customer = $account->customer;
        $order = $this->orders->save($company, null, [
            'customer' => $customer, 'address_id' => $method === 'delivery' ? $customer->addresses()->where('company_id', $company->id)->orderByDesc('is_default')->value('id') : null,
            'delivery_method' => $method, 'delivery_date' => null, 'delivery_instructions' => null, 'customer_reference' => $reference, 'notes' => 'Added by OrderProgressSeeder.',
        ], [['variant_id' => $goods['variant']->id, 'quantity' => 1]], $staff)->fresh();

        $placed = now()->subHours($hours);
        $at = fn (string $key) => $placed->copy()->addHours(self::TIMES[$key]);

        if ($step === 'placed') {
            $order->update(['status' => 'pending', 'approval_reason' => 'Demo order: approve it to start preparing']);
        }
        if (in_array($step, ['making', 'ready', 'way', 'done'], true)) {
            $order = $this->orders->progress($order, 'making');
        }
        if (in_array($step, ['ready', 'way', 'done'], true)) {
            $order = $this->orders->progress($order, 'ready');
        }
        $order->forceFill(['created_at' => $placed, 'making_at' => $order->making_at ? $at('making') : null, 'ready_at' => $order->ready_at ? $at('ready') : null])->save();

        if (in_array($step, ['way', 'done'], true)) {
            ['note' => $note, 'invoice' => $invoice] = $this->deliveries->dispatch($company, $order, $goods['location'], $order->lines()->pluck('quantity', 'id')->all(), null, $staff, unpaid: true);
            // Paid, so the demo customer never owes anything or gets a reminder.
            if ((float) $invoice->total > 0) {
                $this->invoices->recordPayment($company, $customer, ['paid_on' => today()->toDateString(), 'method' => 'bank_transfer', 'amount' => (float) $invoice->total, 'reference' => $reference, 'notes' => null], [$invoice->id => (float) $invoice->total], $staff, $order);
            }
            if ($step === 'done') {
                $note = $this->deliveries->markDelivered($note, $customer->name, $staff);
            }
            $note->forceFill(['dispatched_at' => $at('way'), 'delivered_at' => $step === 'done' ? $at('done') : null])->save();
        }
    }
}
