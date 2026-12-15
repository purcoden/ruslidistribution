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
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\SalesOrder;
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
    public function __construct(
        private readonly OrderPricer $pricer,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    /**
     * What an order would cost and whether it can be taken, without saving anything.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    public function preview(Company $company, Customer $customer, array $lines, ?int $exceptOrderId = null): array
    {
        $profile = $this->profile($company, $customer);
        $priced = $this->pricer->price($company, $profile, $lines, $exceptOrderId);
        $check = CreditCheck::evaluate($profile, $company, $priced['total'], $exceptOrderId);

        return $priced + [
            'credit' => CreditCheck::position($profile, $company, $exceptOrderId),
            'approval' => array_merge($check['approval'], $priced['below_cost']),
            'warnings' => $check['warnings'],
            'refuse' => $check['refuse'],
            'term' => $this->term($profile)?->description(),
        ];
    }

    /**
     * @param  array{customer: Customer, delivery_date: ?string, address_id: ?int, delivery_instructions: ?string, customer_reference: ?string, notes: ?string, channel?: string}  $data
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

            $priced = $this->pricer->price($company, $profile, $lines, $order?->id);
            $check = CreditCheck::evaluate($profile, $company, $priced['total'], $order?->id);

            if ($check['refuse']) {
                throw ValidationException::withMessages(['customer_id' => $check['refuse']]);
            }

            $reasons = array_merge($check['approval'], $priced['below_cost']);
            $selfApproved = $reasons !== [] && $user?->can('orders.approve');
            $needsApproval = $reasons !== [] && ! $selfApproved;
            $term = $this->term($profile);

            $attributes = [
                'customer_id' => $customer->id,
                'delivery_date' => $data['delivery_date'] ?: null,
                'delivery_address' => $this->address($customer, $data['address_id'] ?? null),
                'delivery_instructions' => $data['delivery_instructions'] ?: null,
                'customer_reference' => $data['customer_reference'] ?: null,
                'notes' => $data['notes'] ?: null,
                'payment_term_id' => $term?->id, 'payment_term_name' => $term?->name,
                'subtotal' => $priced['subtotal'], 'gst' => $priced['gst'], 'total' => $priced['total'],
                'status' => $needsApproval ? 'pending' : 'confirmed',
                'approval_reason' => $reasons ? implode('; ', $reasons) : null,
                'decided_by' => $selfApproved ? $user?->id : null,
                'decided_at' => $selfApproved ? now() : null,
                'decision_note' => $selfApproved ? 'Approved when the order was saved.' : null,
            ];

            if ($order) {
                $order->fill($attributes)->save();
                $order->lines()->delete();
            } else {
                $order = SalesOrder::query()->create($attributes + [
                    'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'SO'), 'channel' => $data['channel'] ?? 'staff',
                    'order_date' => today(), 'created_by' => $user?->id,
                ]);
            }

            foreach ($priced['lines'] as $i => $line) {
                $order->lines()->save(new SalesOrderLine(collect($line)->except(['price_note', 'on_hand', 'available'])->all() + ['sort' => $i]));
            }

            return [$order->load('lines'), $check['warnings'], $needsApproval, $selfApproved];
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

            return $locked;
        });

        $this->logger->log(ActivityEvent::SalesOrderCancelled, "Cancelled sales order {$order->number}".($note ? ": {$note}" : '').'. Its stock is free again.');
        $this->tell($order, $user, 'Order cancelled', "{$user->name} cancelled {$order->number}.");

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

    private function term(CustomerProfile $profile): ?PaymentTerm
    {
        return ($profile->payment_term_id ? PaymentTerm::query()->find($profile->payment_term_id) : null) ?? PaymentTerm::defaultFor($profile->company_id);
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
