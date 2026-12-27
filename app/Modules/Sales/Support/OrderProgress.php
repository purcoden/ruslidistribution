<?php

namespace App\Modules\Sales\Support;

use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\DeliveryNote;
use App\Modules\Sales\Models\SalesOrder;
use Carbon\CarbonInterface;

/**
 * How far an order is, step by step, in the words the customer reads. Staff set "packing" and "ready" by hand;
 * the other steps follow from the order itself: its approval, payment, delivery notes and hand-over.
 */
final class OrderProgress
{
    /** What a company does between preparing and ready: key => label in Settings. */
    public const MAKING = ['packing' => 'Packing', 'cooking' => 'Cooking'];

    /** The steps staff move an order to. Dispatching and delivering have their own pages. */
    public const BY_HAND = ['preparing', 'making', 'ready'];

    /**
     * Null when there is nothing to follow: counter sales, and orders that were rejected or cancelled.
     *
     * @return array{current: string, scene: string, label: string, title: string, text: string, done: bool, steps: list<array{key: string, label: string, state: string, at: string|null}>}|null
     */
    public static function of(SalesOrder $order, Company $company): ?array
    {
        if ($order->channel === 'pos' || ! in_array($order->status, ['pending', 'confirmed', 'completed'], true)) {
            return null;
        }

        $order->loadMissing(['lines', 'deliveryNotes']);
        $pickup = $order->delivery_method === 'pickup';
        $current = self::current($order, $pickup);
        $labels = self::labels($company, $pickup);
        $position = array_search($current, array_keys($labels), true);
        $times = self::times($order);
        [$title, $text] = self::words($order, $company, $current, $pickup);

        $steps = [];
        foreach (array_keys($labels) as $i => $key) {
            $steps[] = [
                'key' => $key, 'label' => $labels[$key],
                'state' => $i < $position || $current === 'done' ? 'done' : ($i === $position ? 'current' : 'next'),
                'at' => $i <= $position ? $times[$key]?->toIso8601String() : null,
            ];
        }

        return [
            'current' => $current,
            'scene' => $current === 'making' ? self::making($company) : $current,
            'label' => $labels[$current], 'title' => $title, 'text' => $text,
            'done' => $current === 'done', 'steps' => $steps,
        ];
    }

    /** What photos() reads, for eager loading. */
    public const PHOTO_RELATIONS = ['lines.variant.photo', 'lines.variant.product.mainPhoto'];

    /**
     * Up to three photos of what was ordered, for the pictures of the goods going into the cart and the box:
     * one of each product first, then second pieces of the same.
     *
     * @return list<string>
     */
    public static function photos(SalesOrder $order): array
    {
        $order->loadMissing(self::PHOTO_RELATIONS);
        $lines = $order->lines->map(fn ($l) => [$l->variant?->photo?->url() ?? $l->variant?->product?->photoUrl(), (float) $l->quantity])->filter(fn ($l) => $l[0])->values();

        return collect([0, 1, 2])->flatMap(fn (int $round) => $lines->filter(fn ($l) => $l[1] > $round)->pluck(0))->take(3)->all();
    }

    /** Staff can move the order between the steps before it leaves. */
    public static function movable(SalesOrder $order): bool
    {
        return $order->channel !== 'pos' && $order->status === 'confirmed' && (float) $order->lines->sum('shipped_base') === 0.0;
    }

    private static function current(SalesOrder $order, bool $pickup): string
    {
        if ($order->status === 'pending') {
            return 'placed';
        }
        $notes = $order->deliveryNotes;
        if ($notes->isNotEmpty()) {
            $handedOver = $order->status === 'completed' && $notes->every(fn (DeliveryNote $n) => $n->status === 'delivered');

            return $handedOver ? 'done' : ($pickup ? 'ready' : 'way');
        }

        return match (true) {
            $order->status === 'completed' => 'done',
            $order->ready_at !== null => 'ready',
            $order->making_at !== null => 'making',
            $order->awaitsPayment() => 'placed',
            default => 'preparing',
        };
    }

    /** @return array<string, string> */
    private static function labels(Company $company, bool $pickup): array
    {
        $labels = ['placed' => 'Received', 'preparing' => 'Preparing', 'making' => self::MAKING[self::making($company)]];

        return $labels + ($pickup
            ? ['ready' => 'Ready to collect', 'done' => 'Collected']
            : ['ready' => 'Ready to send', 'way' => 'On the way', 'done' => 'Delivered']);
    }

    private static function making(Company $company): string
    {
        return isset(self::MAKING[$company->order_making]) ? $company->order_making : 'packing';
    }

    /** @return array<string, CarbonInterface|null> */
    private static function times(SalesOrder $order): array
    {
        return [
            'placed' => $order->created_at,
            // Orders paid first start when the money is in, which has no single time.
            'preparing' => $order->decided_at ?? ($order->pay_first ? null : $order->created_at),
            'making' => $order->making_at,
            'ready' => $order->ready_at,
            'way' => $order->deliveryNotes->min('dispatched_at'),
            'done' => $order->deliveryNotes->max('delivered_at'),
        ];
    }

    /** @return array{0: string, 1: string} */
    private static function words(SalesOrder $order, Company $company, string $current, bool $pickup): array
    {
        $partly = $order->status === 'confirmed' || $order->deliveryNotes->contains(fn (DeliveryNote $n) => $n->status === 'delivered');

        return match ($current) {
            'placed' => $order->status === 'pending'
                ? ['We’ve got your order', 'We’re checking it and will confirm it soon.']
                : ['Waiting for your payment', 'We start on your order as soon as your payment is in.'],
            'preparing' => ['We’re preparing your order', 'Our team is collecting your items.'],
            'making' => self::making($company) === 'cooking'
                ? ['Your order is being cooked', 'It’s on the stove right now.']
                : ['Your order is being packed', 'We check every item before it goes in the box.'],
            'ready' => $pickup
                ? ['Your order is ready to collect', 'Bring your order number when you pick it up.']
                : ['Your order is ready to go', 'It leaves with our next delivery.'],
            'way' => $partly
                ? ['Your order is arriving in parts', 'Some of it has left our warehouse. The rest follows.']
                : ['Your order is on its way', 'Our driver is on the road with it.'],
            default => [$pickup ? 'You’ve got your order' : 'Your order has arrived', "Thanks for shopping with {$company->name}."],
        };
    }
}
