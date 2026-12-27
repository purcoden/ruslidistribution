<?php

namespace App\Modules\Sales\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAddress;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\PaymentGateway;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderDestination;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes, changes, approves and cancels customer orders. Prices, GST, credit and approval are all decided here.
 */
final class SalesOrderService
{
    /** How a customer pays for a web order. "account" uses the customer's payment terms. */
    public const PAYMENT_METHODS = [
        'account' => 'On account', 'pay_now' => 'Pay now (0 days)', 'prepaid' => 'Pay before delivery',
        'square' => 'Card (Visa, Mastercard)', 'paypal' => 'PayPal', 'wise' => 'Wise',
        'bank_transfer' => 'Bank transfer', 'payid' => 'PayID', 'cod' => 'Cash on delivery',
    ];

    public function __construct(
        private readonly CheckoutPricer $pricer,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    /**
     * What an order would cost and whether it can be taken, without saving anything. Without a customer: for a guest of a retail shop.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    public function preview(Company $company, ?Customer $customer, array $lines, ?int $exceptOrderId = null, array $options = []): array
    {
        if (! $customer) {
            $priced = $this->pricer->price($company, null, $lines, null, $options);

            return $priced + ['approval' => $priced['below_cost'], 'warnings' => [], 'refuse' => null];
        }
        $profile = $this->profile($company, $customer);
        $order = $exceptOrderId ? SalesOrder::query()->where('company_id', $company->id)->with('lines')->find($exceptOrderId) : null;
        $priced = $this->pricer->price($company, $profile, $lines, $exceptOrderId, $options + $this->keptOptions($order) + $this->pointOptions($profile, $order));
        $payment = $options['payment_method'] ?? $order?->payment_method;
        $check = CreditCheck::evaluate($profile, $company, $priced['total'], $exceptOrderId, $this->payFirst($payment, $profile));

        return $priced + [
            'credit' => CreditCheck::position($profile, $company, $exceptOrderId),
            'approval' => array_merge($check['approval'], $priced['below_cost']),
            'warnings' => $check['warnings'],
            'refuse' => $check['refuse'],
            'term' => $this->term($profile)?->description(),
        ];
    }

    /**
     * Ways to pay a company's web store can offer, key => label. The wholesale store (ANA Food) asks when the customer
     * pays, the retail shops how.
     *
     * @return array<string, string>
     */
    public static function webPaymentChoices(Company $company): array
    {
        $keys = $company->isWholesale() ? ['account', 'pay_now', 'prepaid', 'cod'] : ['account', 'bank_transfer', 'payid', 'cod'];

        return array_intersect_key(self::PAYMENT_METHODS, array_flip($keys));
    }

    /**
     * The ones staff switched on in Settings → Payment terms. Until they choose: everything, but no cash on delivery
     * for wholesale. Card, PayPal and Wise join in when they are set up (Settings → Card & online payments).
     *
     * @return list<string>
     */
    public static function webPaymentMethods(Company $company): array
    {
        $choices = array_keys(self::webPaymentChoices($company));

        return [...array_intersect($choices, $company->web_payment_methods ?? array_diff($choices, $company->isWholesale() ? ['cod'] : [])), ...PaymentGateway::online($company)];
    }

    /**
     * Payment methods this customer can choose on the web store, key => label. The term staff gave the customer (or
     * the company default) decides: days or end of month opens "on account" with that term, and a customer who must pay
     * before delivery gets no later option where the store offers that one.
     *
     * @return array<string, string>
     */
    public function paymentMethods(Company $company, Customer $customer): array
    {
        $term = $this->term($this->profile($company, $customer));
        $methods = array_intersect_key(self::PAYMENT_METHODS, array_flip(self::webPaymentMethods($company)));
        if ($term?->type === 'prepaid' && isset($methods['prepaid'])) {
            return array_intersect_key($methods, ['prepaid' => true] + PaymentGateway::PROVIDERS);
        }

        $sameAsPayNow = isset($methods['pay_now']) && $term?->type === 'days' && $term->days === 0;
        if (isset($methods['account']) && $term && $term->type !== 'prepaid' && ! $sameAsPayNow) {
            $methods['account'] = "On account ({$term->name})";
        } else {
            unset($methods['account']);
        }

        return $methods;
    }

    /**
     * Without delivery_method, promo_code or payment_method in $data an existing order keeps its own.
     *
     * With destinations every line names one by its position in the list ("destination"); an existing order without
     * them in $data keeps its single delivery address.
     *
     * @param  array{points?: int, destinations?: list<array<string, ?string>>, customer: Customer, delivery_date: ?string, address_id: ?int, delivery_instructions: ?string, customer_reference: ?string, notes: ?string, channel?: string, delivery_method?: string, promo_code?: ?string, payment_method?: ?string}  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function save(Company $company, ?SalesOrder $order, array $data, array $lines, ?User $user): SalesOrder
    {
        $customer = $data['customer'];
        $profile = $this->profile($company, $customer);

        $saved = DB::transaction(function () use ($company, $order, $data, $lines, $user, $customer, $profile) {
            if ($order) {
                $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail()->load('lines');
                if (! $order->isEditable()) {
                    throw ValidationException::withMessages(['order' => "{$order->number} is {$order->statusLabel()} and can't be changed now."]);
                }
            }

            Points::lock($profile);
            $options = array_intersect_key($data, array_flip(['delivery_method', 'points'])) + $this->pointOptions($profile, $order)
                + (array_key_exists('promo_code', $data) ? ['promo_code' => $data['promo_code'], 'delivery_method' => $order?->delivery_method, 'promotions' => $this->promotionsOf($order)] : $this->keptOptions($order))
                + ['places' => self::places($customer, $data['destinations'] ?? [], $data['address_id'] ?? null)];
            $priced = $this->pricer->price($company, $profile, $lines, $order?->id, $options, lockPromo: true);
            if ($priced['promo'] && ! $priced['promo']['valid']) {
                throw ValidationException::withMessages(['promo_code' => $priced['promo']['error']]);
            }
            if ($priced['points']['used'] < (int) ($data['points'] ?? 0)) {
                throw ValidationException::withMessages(['points' => 'You can’t use that many points on this order any more. Check your points and try again.']);
            }
            $payment = $data['payment_method'] ?? $order?->payment_method;
            $payFirst = $this->payFirst($payment, $profile);
            $check = CreditCheck::evaluate($profile, $company, $priced['total'], $order?->id, $payFirst);

            if ($check['refuse']) {
                throw ValidationException::withMessages(['customer_id' => $check['refuse']]);
            }

            if ($payment !== null && $payment !== $order?->payment_method && ! array_key_exists($payment, $this->paymentMethods($company, $customer))) {
                throw ValidationException::withMessages(['payment_method' => 'Choose one of the payment methods offered.']);
            }

            $reasons = array_merge($check['approval'], $priced['below_cost']);
            $selfApproved = $reasons !== [] && $user?->can('orders.approve');
            $needsApproval = $reasons !== [] && ! $selfApproved;
            // Only "on account" uses the customer's term. Every other way to pay means the invoice is due straight away.
            $term = $payment === null || $payment === 'account' ? $this->term($profile) : null;

            $destinations = $priced['delivery_method'] === 'delivery' ? array_values($data['destinations'] ?? []) : [];
            if ($destinations !== [] && array_diff(array_column($priced['lines'], 'destination'), array_keys($destinations)) !== []) {
                throw ValidationException::withMessages(['destinations' => 'Choose an address for every item.']);
            }

            $attributes = [
                'customer_id' => $customer->id,
                'delivery_date' => $data['delivery_date'] ?: null,
                'delivery_address' => $destinations !== [] ? null : $this->address($customer, $data['address_id'] ?? null),
                'delivery_instructions' => $data['delivery_instructions'] ?: null,
                'customer_reference' => $data['customer_reference'] ?: null,
                'notes' => $data['notes'] ?: null,
                'payment_term_id' => $term?->id, 'payment_term_name' => $term?->name ?? ($payment ? self::PAYMENT_METHODS[$payment] : null),
                'payment_method' => $payment, 'pay_first' => $payFirst,
                'delivery_method' => $priced['delivery_method'],
                'delivery_fee' => $priced['delivery_fee'], 'delivery_gst' => $priced['delivery_gst'],
                'promo_code' => $priced['promo']['code'] ?? ($priced['discount_percent'] > 0 ? $order?->promo_code : null),
                'discount_percent' => $priced['discount_percent'],
                'points_used' => $priced['points']['used'], 'points_discount' => $priced['points']['amount'],
                'subtotal' => $priced['subtotal'], 'gst' => $priced['gst'], 'total' => $priced['total'],
                'status' => $needsApproval ? 'pending' : 'confirmed',
                'approval_reason' => $reasons ? implode('; ', $reasons) : null,
                'decided_by' => $selfApproved ? $user?->id : null,
                'decided_at' => $selfApproved ? now() : null,
                'decision_note' => $selfApproved ? 'Approved when the order was saved.' : null,
            ];

            if ($order) {
                $previous = $order->customer_id !== $customer->id ? $this->profileOf($order) : null;
                if ($previous) {
                    Points::settle($order, $previous, 0);
                }
                // Changed goods have to be packed again.
                $order->fill($attributes + ['making_at' => null, 'ready_at' => null])->save();
                $order->lines()->delete();
                $order->destinations()->delete();
            } else {
                $order = SalesOrder::query()->create($attributes + [
                    'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'SO'), 'channel' => $data['channel'] ?? 'staff',
                    'order_date' => today(), 'created_by' => $user?->id,
                ]);
            }

            Points::settle($order, $profile, (int) $order->points_used);
            $stops = $this->saveDestinations($order, $destinations, $priced['deliveries']);
            foreach ($priced['lines'] as $i => $line) {
                $order->lines()->save(new SalesOrderLine(collect($line)->except(OrderPricer::NOT_STORED)->all()
                    + ['sort' => $i, 'destination_id' => $stops[$line['destination']]->id ?? null]));
            }

            if (($promo = $priced['promo']['model'] ?? null) && $order->wasRecentlyCreated) {
                if ($promo->max_uses !== null && $promo->used_count >= $promo->max_uses) {
                    throw ValidationException::withMessages(['promo_code' => 'This promo code has been used up.']);
                }
                $promo->increment('used_count');
            }

            return [$order->load(['lines', 'destinations']), $check['warnings'], $needsApproval, $selfApproved];
        });

        [$order, $warnings, $needsApproval] = $saved;
        $isNew = $order->wasRecentlyCreated;
        $what = "{$order->number} for {$customer->name} ({$order->lines->count()} ".($order->lines->count() === 1 ? 'line' : 'lines').', '.Money::format($order->total).')';

        $this->logger->log($isNew ? ActivityEvent::SalesOrderCreated : ActivityEvent::SalesOrderUpdated, ($isNew ? 'Created' : 'Updated')." sales order {$what}".($order->approval_reason ? ". Held: {$order->approval_reason}" : '').($warnings ? '. Warning: '.implode('; ', $warnings) : '').'.');

        if ($needsApproval) {
            $this->notifier->withPermission($company->id, 'orders.approve', 'Order waiting for approval', ($user?->name ?? $customer->name)." saved {$what}. {$order->approval_reason}.", 'order', route('sales.orders.show', $order));
        } elseif (($data['channel'] ?? 'staff') === 'web') {
            $this->notifier->withPermission($company->id, 'deliveries.create', 'New web order', "{$customer->name} placed {$what}.", 'order', route('sales.orders.show', $order));
        }

        if ($isNew && $order->channel === 'web') {
            CustomerMail::orderReceived($company, $order);
        }

        $order->setAttribute('warnings', $warnings);

        return $order;
    }

    public function approve(SalesOrder $order, User $user, ?string $note): SalesOrder
    {
        $order = $this->decide($order, 'pending', 'confirmed', $user, $note);
        $this->logger->log(ActivityEvent::SalesOrderApproved, "Approved sales order {$order->number} ({$order->approval_reason}).");
        $this->tell($order, $user, 'Order approved', "{$user->name} approved {$order->number}.");

        return $order;
    }

    public function reject(SalesOrder $order, User $user, ?string $note): SalesOrder
    {
        $order = $this->decide($order, 'pending', 'rejected', $user, $note);
        $this->logger->log(ActivityEvent::SalesOrderRejected, "Rejected sales order {$order->number}".($note ? ": {$note}" : '').'.');
        $this->tell($order, $user, 'Order rejected', "{$user->name} rejected {$order->number}".($note ? ": {$note}" : '.'));

        return $order;
    }

    public function cancel(SalesOrder $order, User $user, ?string $note): SalesOrder
    {
        $order = DB::transaction(function () use ($order, $note, $user) {
            $locked = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail()->load('lines');
            if (! $locked->isOpen() || (float) $locked->lines->sum('shipped_base') > 0) {
                throw ValidationException::withMessages(['order' => "{$locked->number} is {$locked->statusLabel()} and can't be cancelled."]);
            }
            $locked->update(['status' => 'cancelled', 'cancelled_at' => now(), 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note ?: null]);
            $this->returnPoints($locked);

            return $locked;
        });

        $this->logger->log(ActivityEvent::SalesOrderCancelled, "Cancelled sales order {$order->number}".($note ? ": {$note}" : '').'. Its stock is free again.');
        $this->tell($order, $user, 'Order cancelled', "{$user->name} cancelled {$order->number}.");

        return $order;
    }

    /** Moves an order between preparing, packing (or cooking) and ready, for the customer to follow. */
    public function progress(SalesOrder $order, string $step): SalesOrder
    {
        $company = $order->company()->firstOrFail();
        $order = DB::transaction(function () use ($order, $step) {
            $locked = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail()->load('lines');
            if (! OrderProgress::movable($locked)) {
                throw ValidationException::withMessages(['order' => "{$locked->number} is {$locked->statusLabel()} or already on its way. Refresh the page."]);
            }
            $locked->update([
                'making_at' => match ($step) {
                    'preparing' => null,
                    'making' => $locked->making_at ?? now(),
                    default => $locked->making_at,
                },
                'ready_at' => $step === 'ready' ? ($locked->ready_at ?? now()) : null,
            ]);

            return $locked;
        });

        $label = OrderProgress::of($order, $company)['label'];
        $this->logger->log(ActivityEvent::SalesOrderUpdated, "Moved {$order->number} to “{$label}”.");

        return $order;
    }

    private function decide(SalesOrder $order, string $from, string $to, User $user, ?string $note): SalesOrder
    {
        return DB::transaction(function () use ($order, $from, $to, $user, $note) {
            $locked = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== $from) {
                throw ValidationException::withMessages(['order' => "{$locked->number} is {$locked->statusLabel()}. Refresh the page."]);
            }
            $locked->update(['status' => $to, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note ?: null]);
            if ($to === 'rejected') {
                $this->returnPoints($locked);
            }

            return $locked;
        });
    }

    private function tell(SalesOrder $order, User $by, string $title, string $body): void
    {
        if ($order->created_by && $order->created_by !== $by->id && ($creator = User::query()->find($order->created_by))) {
            $this->notifier->user($creator, $title, $body, 'order', route('sales.orders.show', $order), $order->company_id);
        }
    }

    private function profile(Company $company, Customer $customer): CustomerProfile
    {
        return CustomerProfile::query()->where('company_id', $company->id)->where('customer_id', $customer->id)->first()
            ?? throw ValidationException::withMessages(['customer_id' => "{$customer->name} isn't a customer of {$company->name}."]);
    }

    /**
     * What changing an order leaves as it was: how it is delivered and its discount.
     *
     * @return array<string, mixed>
     */
    private function keptOptions(?SalesOrder $order): array
    {
        return $order ? [
            'delivery_method' => $order->delivery_method, 'discount_percent' => (float) $order->discount_percent, 'discount_source' => $order->promo_code ? 'promo' : 'discount', 'promotions' => $this->promotionsOf($order),
        ] : [];
    }

    /**
     * @return list<int>
     */
    private function promotionsOf(?SalesOrder $order): array
    {
        return $order ? $order->lines->pluck('promotion_id')->filter()->unique()->values()->all() : [];
    }

    /**
     * The points already on an order stay on it, and count as the customer's to use there.
     *
     * @return array{points: int, points_balance: int}
     */
    private function pointOptions(CustomerProfile $profile, ?SalesOrder $order): array
    {
        $onOrder = $order && $order->customer_id === $profile->customer_id ? (int) $order->points_used : 0;

        return ['points' => $onOrder, 'points_balance' => Points::balance($profile) + $onOrder];
    }

    /**
     * Where the goods go, by position of the destination: the delivery fee can depend on the distance.
     *
     * @param  list<array<string, mixed>>  $destinations
     * @return array<int, array{suburb: ?string, postcode: ?string}>
     */
    public static function places(Customer $customer, array $destinations, ?int $addressId): array
    {
        if ($destinations !== []) {
            return array_map(fn ($to) => ['suburb' => $to['suburb'] ?? null, 'postcode' => $to['postcode'] ?? null], array_values($destinations));
        }
        $address = $addressId ? CustomerAddress::query()->where('customer_id', $customer->id)->find($addressId) : null;

        return $address ? [['suburb' => $address->suburb, 'postcode' => $address->postcode]] : [];
    }

    private function returnPoints(SalesOrder $order): void
    {
        if ($order->points_used > 0 && ($profile = $this->profileOf($order))) {
            Points::settle($order, $profile, 0);
        }
    }

    private function profileOf(SalesOrder $order): ?CustomerProfile
    {
        return CustomerProfile::query()->where('company_id', $order->company_id)->where('customer_id', $order->customer_id)->first();
    }

    /** Whether the goods wait for the money: chosen at checkout, or the customer's own term says so. */
    private function payFirst(?string $payment, CustomerProfile $profile): bool
    {
        return $payment === 'prepaid' || isset(PaymentGateway::PROVIDERS[$payment]) || (in_array($payment, [null, 'account'], true) && $this->term($profile)?->type === 'prepaid');
    }

    private function term(CustomerProfile $profile): ?PaymentTerm
    {
        return ($profile->payment_term_id ? PaymentTerm::query()->find($profile->payment_term_id) : null) ?? PaymentTerm::defaultFor($profile->company_id);
    }

    /**
     * Writes the addresses that have goods going to them, and sums them up in delivery_address for lists and searches.
     *
     * @param  list<array<string, ?string>>  $destinations
     * @param  array<int, array{goods: float, fee: float, gst: float}>  $deliveries
     * @return array<int, SalesOrderDestination>
     */
    private function saveDestinations(SalesOrder $order, array $destinations, array $deliveries): array
    {
        $saved = [];
        foreach (array_intersect_key($destinations, $deliveries) as $i => $destination) {
            $saved[$i] = $order->destinations()->create([
                'recipient' => $destination['recipient'], 'phone' => $destination['phone'] ?? null, 'email' => $destination['email'] ?? null,
                'address_line' => $destination['address_line'], 'suburb' => $destination['suburb'], 'state' => $destination['state'], 'postcode' => $destination['postcode'],
                'instructions' => $destination['instructions'] ?? null, 'delivery_fee' => $deliveries[$i]['fee'], 'delivery_gst' => $deliveries[$i]['gst'], 'sort' => $i,
            ]);
        }

        if ($saved !== []) {
            $all = collect($saved);
            $order->update(['delivery_address' => mb_substr($all->count() === 1
                ? $all->first()->recipient.' · '.$all->first()->oneLine()
                : $all->count().' addresses: '.$all->map->place()->implode('; '), 0, 300)]);
        }

        return $saved;
    }

    private function address(Customer $customer, ?int $addressId): ?string
    {
        if (! $addressId) {
            return null;
        }
        $address = CustomerAddress::query()->where('customer_id', $customer->id)->find($addressId)
            ?? throw ValidationException::withMessages(['address_id' => 'Choose one of the customer’s addresses.']);

        return mb_substr(collect([$address->label ?: $address->recipient, $address->oneLine()])->filter()->implode(' · '), 0, 300);
    }
}
