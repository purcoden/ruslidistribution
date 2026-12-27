<?php

namespace App\Modules\Store\Support;

use App\Models\User;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\UnitPrice;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerAddress;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PaymentGateway;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Models\Promotion;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Availability;
use App\Modules\Sales\Support\CheckoutPricer;
use App\Modules\Sales\Support\CreditCheck;
use App\Modules\Sales\Support\OnlinePayments;
use App\Modules\Sales\Support\OrderProgress;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\PriceResolver;
use App\Modules\Sales\Support\Receivables;
use App\Modules\Sales\Support\SalesOrderService;
use App\Modules\Sales\Support\Tiers;
use App\Modules\Store\Models\StoreTestimonial;
use App\Support\CompanyContext;
use Illuminate\Support\Collection;

/**
 * Shapes records the way the web store's React code expects them (resources/storefront/types).
 * Prices are those of the given customer; without one the shop gets no prices at all.
 */
final class StorefrontPresenter
{
    /** @var array<int, array{average: ?float, count: int}> */
    private array $ratings = [];

    /** @var Collection<int, Promotion>|null */
    private ?Collection $promotions = null;

    /** @var array<int, int> photos that show one variant */
    private array $variantPhotos = [];

    /** The shop shows three tiers; price levels map onto them by their order. */
    public const TIERS = ['retail', 'agen', 'grosir'];

    private const PALETTE = [
        ['pouch-chip', '#3D7B1B', '#D97706'], ['jar-nut', '#0B3E1D', '#8DBA18'], ['wafer-box', '#B45309', '#FDE68A'],
        ['stick-pack', '#7C2D12', '#FDBA74'], ['cookie-tin', '#1E3A8A', '#93C5FD'], ['bar-pack', '#5B21B6', '#C4B5FD'],
    ];

    public function __construct(private readonly PriceResolver $prices) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function products(Company $company, ?CustomerProfile $profile, bool $withPrices): array
    {
        $variants = ProductVariant::query()->where('company_id', $company->id)
            ->whereHas('product', fn ($q) => $q->where('active', true)->where('web_visible', true)->where('type', 'stock'))
            ->with(['product.units', 'product.category', 'product.brand', 'product.mainPhoto', 'product.photos', 'photo', 'barcodes'])
            ->orderBy('sort')->orderBy('sku')->get()
            ->sortBy(fn ($v) => [$v->product->featured ? 0 : 1, $v->product->name, $v->sort])->values();

        $this->prices->preloadBreaks($variants->modelKeys());
        if ($profile?->price_level_id) {
            $this->prices->preload([$profile->price_level_id], $variants->modelKeys());
        }
        $stock = Availability::for($company->id, $variants->modelKeys());
        $categories = $variants->map(fn ($v) => $v->product->category?->name)->filter()->unique()->values();
        // Published reviews per product: average stars and how many.
        $this->ratings = StoreTestimonial::query()->where('company_id', $company->id)->where('published', true)->whereNotNull('product_id')
            ->selectRaw('product_id, avg(rating) as average, count(*) as total')->groupBy('product_id')->get()
            ->mapWithKeys(fn ($r) => [$r->product_id => ['average' => $r->average !== null ? round((float) $r->average, 1) : null, 'count' => (int) $r->total]])->all();

        $this->promotions = Promotion::current($company->id);
        $this->variantPhotos = $variants->whereNotNull('photo_id')->pluck('photo_id', 'photo_id')->all();

        return $variants->map(fn (ProductVariant $v) => $this->product($v, $profile, $withPrices, $stock[$v->id]['available'], $categories, $company))->all();
    }

    /**
     * @param  Collection<int, string>  $categories
     * @return array<string, mixed>
     */
    private function product(ProductVariant $variant, ?CustomerProfile $profile, bool $withPrices, float $available, Collection $categories, Company $company): array
    {
        $product = $variant->product;
        [$pack, $carton] = self::units($variant);
        $factor = (int) $carton->factor;
        $barcode = $variant->barcodes->firstWhere('unit_id', $pack->id) ?? $variant->barcodes->first();
        [$style, $accent, $second] = self::PALETTE[max(0, (int) $categories->search($product->category?->name)) % count(self::PALETTE)];

        $packQuote = $withPrices ? $this->prices->quote($variant, $pack, $profile) : null;
        $cartonQuote = $withPrices ? $this->prices->quote($variant, $carton, $profile) : null;
        $tiers = [];
        if ($withPrices) {
            $breaks = array_values(array_filter($this->prices->breaksFor($variant, $carton), fn ($b) => $b[0] > 1));
            $mins = array_merge([1.0], array_column($breaks, 0));
            foreach ($mins as $i => $min) {
                $next = $mins[$i + 1] ?? null;
                $plural = str($carton->name)->plural()->toString();
                $tiers[] = [
                    'minQty' => $min,
                    'pricePerCarton' => $this->prices->quote($variant, $carton, $profile, null, $min)->price,
                    'label' => $next ? StockLedger::qty($min).'–'.StockLedger::qty($next - 1).' '.$plural : StockLedger::qty($min).'+ '.$plural,
                ];
            }
        }

        $content = $variant->contentLabel();
        $images = $this->images($variant);

        return [
            'id' => (string) $variant->id,
            'sku' => $variant->sku,
            'barcode' => $barcode?->code ?? '',
            'name' => $product->name.($variant->optionLabel() ? ' · '.implode(' / ', $variant->options) : ''),
            'brand' => $product->brand?->name ?? $company->name,
            'category' => $product->category?->name ?? 'Other',
            'description' => (string) $product->description,
            'netWeight' => trim(($content ? str_replace(' ', '', $content) : '').($factor > 1 ? ' × '.$factor.' '.str($pack->name)->lower()->plural() : '')) ?: $pack->name,
            'packsPerCarton' => $factor,
            'packUnitId' => $pack->id,
            'cartonUnitId' => $carton->id,
            'packUnitName' => $pack->name,
            'cartonUnitName' => $carton->name,
            'pricePerCarton' => $cartonQuote?->price ?? 0,
            'pricePerPack' => $packQuote?->price ?? 0,
            'listPricePerCarton' => $cartonQuote?->base ?? 0,
            'listPricePerPack' => $packQuote?->base ?? 0,
            'tiers' => $tiers,
            'stockCartons' => max(0, (int) floor($available / max(1, $factor))),
            'stockPacks' => max(0, (int) floor($available)),
            'packagingStyle' => $style,
            'accentColor' => $accent,
            'secondaryColor' => $second,
            'image' => $images[0] ?? null,
            // The product's main photo, for a card that stands for all its variants.
            'cover' => $product->photoUrl(),
            // "$4.80 per kg" from the net content, for groceries.
            'unitPrice' => $packQuote ? UnitPrice::label($variant, (float) $packQuote->price) : null,
            'size' => $content && ! ($variant->content_unit === 'ea' && (float) $variant->content_quantity === 1.0) ? $content : null,
            'origin' => $product->origin,
            'ingredients' => $product->ingredients,
            'allergenNote' => $product->allergens,
            'bestSeller' => (bool) $product->featured,
            'refundable' => (bool) $product->refundable,
            'deals' => $this->promotions?->filter(fn (Promotion $p) => $p->coversProduct($product->id, $product->category_id))
                ->map(fn (Promotion $p) => ['id' => $p->id, 'label' => $p->label($withPrices)])->values()->all() ?? [],
            // Lets a shop group colours/sizes of one product and show its gallery and measurements.
            'productId' => (string) $product->id,
            'productName' => $product->name,
            'options' => (object) ($variant->options ?? []),
            'images' => $images,
            'dimensions' => ['width' => self::cm($variant->width_cm), 'height' => self::cm($variant->height_cm), 'depth' => self::cm($variant->length_cm)],
            'weightKg' => $variant->weight_kg !== null ? (float) $variant->weight_kg : null,
            'addedAt' => $product->created_at?->toDateString(),
            // Shown as a badge and on the promo page; the lower price itself is in pricePerPack.
            'rating' => $this->ratings[$product->id] ?? null,
            'sale' => ($percent = $product->salePercentOn()) !== null ? ['percent' => $percent, 'endsOn' => $product->sale_ends_on?->toDateString()] : null,
        ];
    }

    /**
     * The photos to show for a variant: its own first, then the ones that belong to no variant in particular.
     *
     * @return list<string>
     */
    private function images(ProductVariant $variant): array
    {
        $photos = $variant->product->photos;
        $shared = $photos->reject(fn ($photo) => isset($this->variantPhotos[$photo->id]));
        $shown = $variant->photo ? $shared->prepend($variant->photo) : ($shared->isEmpty() ? $photos : $shared);

        return $shown->map(fn ($photo) => $photo->url())->values()->all();
    }

    private static function cm(mixed $value): ?float
    {
        return $value !== null && (float) $value > 0 ? (float) $value : null;
    }

    /**
     * The single unit ("pack") and the largest unit ("carton") of an item. Without a bigger unit both are the single unit.
     *
     * @return array{0: ProductUnit, 1: ProductUnit}
     */
    public static function units(ProductVariant $variant): array
    {
        $units = $variant->product->units->sortBy('factor')->values();
        $pack = $units->firstWhere('factor', 1) ?? $units->first();

        return [$pack, $units->last() ?? $pack];
    }

    public static function tier(?CustomerProfile $profile): string
    {
        if (! $profile?->price_level_id) {
            return 'retail';
        }
        $ids = PriceLevel::query()->where('company_id', $profile->company_id)->orderBy('sort')->orderBy('id')->pluck('id')->all();
        $index = array_search($profile->price_level_id, $ids, true);

        return self::TIERS[min(2, $index === false ? 0 : $index)];
    }

    /**
     * @return array<string, mixed>
     */
    public function account(CustomerAccount $account, CustomerProfile $profile, Company $company, SalesOrderService $orders): array
    {
        $customer = $account->customer;
        $customer->loadMissing('addresses');
        $default = $customer->addresses->first();
        $credit = CreditCheck::position($profile, $company);
        $profile->loadMissing('priceLevel');

        return [
            'id' => 'acc-'.$account->id,
            'name' => $account->name,
            'storeName' => $customer->name,
            'email' => $account->email,
            'news' => $account->news_consent_at !== null,
            'phone' => (string) $customer->phone,
            'role' => 'mitra',
            'tier' => self::tier($profile),
            'tierLabel' => $profile->priceLevel?->name ?? 'Standard prices',
            'nextTier' => Tiers::next($company, $profile),
            'city' => $account->city ?? ($default ? "{$default->suburb}, {$default->state}" : ''),
            'address' => $default?->oneLine() ?? '',
            'abn' => $customer->formattedAbn(),
            'customerCode' => $profile->code,
            'onHold' => $profile->status === 'hold',
            'creditLimit' => $credit['limit'],
            'creditRemaining' => $credit['remaining'],
            'owing' => Receivables::owed($profile),
            'overdue' => $credit['overdue'],
            'paymentMethods' => collect(self::paymentMethods($orders, $company, $profile))->map(fn ($label, $key) => ['id' => $key, 'label' => $label])->values()->all(),
            'addresses' => $customer->addresses->map(fn ($a) => self::address($a, $customer))->values()->all(),
            'recentAddresses' => ShipTo::recent($customer, $company->id),
            'points' => self::points($profile, $company),
        ];
    }

    /**
     * The customer's points and their latest changes. Null while the shop has no points and they hold none.
     *
     * @return array<string, mixed>|null
     */
    private static function points(CustomerProfile $profile, Company $company): ?array
    {
        if (! Points::enabled($company)) {
            return null;
        }
        $balance = Points::balance($profile);

        return [
            'balance' => $balance, 'worth' => Points::worth($company, $balance),
            'history' => $profile->pointEntries()->with('order:id,number')->limit(50)->get()->map(fn ($e) => [
                'id' => $e->id, 'points' => $e->points, 'label' => $e->label(), 'order' => $e->isReferral() ? null : $e->order?->number, 'date' => $e->created_at->toDateString(),
            ])->all(),
        ];
    }

    /**
     * A saved address, with the contact a delivery there would use.
     *
     * @return array<string, mixed>
     */
    public static function address(CustomerAddress $address, Customer $customer): array
    {
        return [
            'id' => $address->id, 'label' => $address->label ?: 'Address', 'line' => $address->oneLine(), 'default' => (bool) $address->is_default, 'own' => ShipTo::isOwn($customer, $address->recipient),
            'recipient' => $address->recipient ?: $customer->name, 'phone' => (string) ($address->phone ?: $customer->phone), 'email' => (string) ($address->email ?: $customer->email),
        ];
    }

    /**
     * What this customer may pay with on the web, key => label. Retail shoppers pay up front:
     * "on account" needs staff to give them their own payment term, the company default doesn't count.
     *
     * @return array<string, string>
     */
    public static function paymentMethods(SalesOrderService $orders, Company $company, CustomerProfile $profile): array
    {
        $methods = $orders->paymentMethods($company, $profile->customer);
        if (Shop::isRetail() && ! $profile->payment_term_id) {
            unset($methods['account']);
        }

        return $methods;
    }

    /**
     * What someone without an account may pay with, key => label. Only the retail shops sell to guests, and never on account.
     *
     * @return array<string, string>
     */
    public static function guestPaymentMethods(Company $company): array
    {
        return Shop::isRetail() ? array_diff_key(array_intersect_key(SalesOrderService::PAYMENT_METHODS, array_flip(SalesOrderService::webPaymentMethods($company))), ['account' => true]) : [];
    }

    /**
     * @return array<string, mixed>
     */
    public static function staff(User $user, Company $company): array
    {
        return [
            'id' => 'staff-'.$user->id,
            'name' => $user->name,
            'storeName' => $company->name,
            'email' => $user->email,
            'phone' => (string) $company->phone,
            'role' => 'kasir',
            'tier' => 'retail',
            'tierLabel' => 'Staff',
            'city' => trim(($company->suburb ?? '').', '.($company->state ?? ''), ', '),
            'address' => collect($company->addressLines())->implode(', '),
            'canSell' => $user->can('pos.create'),
            'canManagePartners' => $user->can('customers.create'),
            'canSeeOrders' => $user->can('orders.view'),
            'maxDiscount' => (float) $company->pos_max_discount,
            'cardAtCounter' => PaymentGateway::counter($company),
            'canOverrideDiscount' => $user->can('orders.approve'),
            'panelUrl' => route('dashboard'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function partner(CustomerProfile $profile): array
    {
        $customer = $profile->customer;
        $address = $customer->relationLoaded('addresses') ? $customer->addresses->firstWhere('company_id', $profile->company_id) : null;

        return [
            'id' => (string) $customer->id,
            'name' => $customer->name,
            'ownerName' => (string) $customer->contact_name,
            'phone' => (string) $customer->phone,
            'city' => $address ? "{$address->suburb}, {$address->state}" : '',
            'address' => $address?->address_line ?? '',
            'tier' => self::tier($profile),
            'creditLimit' => (float) ($profile->credit_limit ?? 0),
            'outstandingCredit' => Receivables::owed($profile),
            'totalOrders' => (int) ($profile->getAttribute('orders_count') ?? 0),
            'joinedAt' => $profile->created_at?->toDateString() ?? '',
            'code' => $profile->code,
            'status' => $profile->status,
        ];
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @return array<string, mixed>
     */
    public static function order(SalesOrder $order, Collection $invoices, string $tier, bool $staff = false): array
    {
        $order->loadMissing(['lines', 'destinations', 'customer', 'deliveryNotes']);
        // Retail shoppers see their order in shelf prices, with GST in them.
        $pricesWithGst = (bool) app(CompanyContext::class)->current()->prices_include_gst;
        $withGst = Shop::isRetail() && $pricesWithGst;
        $goods = round($order->lines->sum(fn ($l) => (float) ($withGst ? $l->total : $l->net)), 2);
        $discount = round($order->lines->whereIn('price_source', ['promo', 'discount'])->sum(fn ($l) => ((float) $l->list_price - (float) $l->unit_price) * (float) $l->quantity), 2);
        // Points and promotions come off the lines: shown as a discount each, so lines and subtotal keep their price.
        $off = fn ($l, float $amount) => ! $withGst && $pricesWithGst ? $amount * 100 / (100 + (float) $l->tax_rate) : $amount;
        $pointsOff = fn ($l) => $off($l, (float) $l->points_discount);
        $dealOff = fn ($l) => $off($l, (float) $l->deal_discount);
        $points = round($order->lines->sum($pointsOff), 2);
        $deals = round($order->lines->sum($dealOff), 2);
        $invoice = $invoices->first();
        $paid = $invoices->sum(fn ($i) => (float) $i->amount_paid + (float) $i->amount_credited);
        $billed = $invoices->sum(fn ($i) => (float) $i->total);
        // Paid with the order: what is still to come, and where to send it.
        $upfront = $order->isOpen() && in_array($order->payment_method, ['pay_now', 'prepaid', ...array_keys(PaymentGateway::PROVIDERS)], true);
        $toPay = $upfront ? $order->outstanding() : 0.0;
        $paidAhead = $upfront && $toPay <= 0.004;

        return [
            'id' => (string) $order->id,
            'orderNumber' => $order->number,
            'invoiceNumber' => $invoice?->number ?? $order->number,
            'source' => $order->channel === 'pos' ? 'pos' : 'online',
            'status' => self::status($order),
            // The steps the customer follows; null for counter sales and cancelled orders.
            'progress' => OrderProgress::of($order, app(CompanyContext::class)->current()),
            'photos' => $staff ? [] : OrderProgress::photos($order),
            'paymentStatus' => $paidAhead ? 'paid' : ($invoices->isEmpty() ? ($upfront ? 'awaiting' : 'not_invoiced') : ($billed - $paid <= 0.004 ? 'paid' : ($invoices->contains(fn ($i) => $i->isOverdue()) ? 'overdue' : ($paid > 0 ? 'partial' : 'unpaid')))),
            'payment' => $toPay > 0.004 ? [
                'amount' => $toPay, 'first' => (bool) $order->pay_first,
                // The bank account only for those who chose to transfer; the buttons for everyone.
                'details' => isset(PaymentGateway::PROVIDERS[$order->payment_method]) ? [] : collect(app(CompanyContext::class)->current()->bankDetails())->map(fn ($value, $label) => ['label' => $label, 'value' => $value])->values()->all(),
                'options' => $staff ? [] : OnlinePayments::options(app(CompanyContext::class)->current(), $order),
            ] : null,
            'partnerId' => $order->customer_id ? (string) $order->customer_id : 'walk-in',
            'storeName' => $order->customer?->name ?? 'Walk-in customer',
            'customerPhone' => (string) $order->customer?->phone,
            'deliveryAddress' => $order->delivery_method === 'pickup' ? (Shop::isRetail() ? 'Store pick-up' : 'Warehouse pick-up') : (string) $order->delivery_address,
            'customerTier' => $tier,
            'items' => $order->lines->map(fn ($l) => [
                'productId' => (string) $l->variant_id,
                'sku' => $l->sku,
                'name' => $l->description,
                'unit' => (int) $l->unit_factor > 1 ? 'carton' : 'pack',
                'unitName' => $l->unit_name,
                'quantity' => (float) $l->quantity,
                'unitPrice' => (float) $l->unit_price,
                'lineTotal' => round((float) ($withGst ? $l->total : $l->net) + $pointsOff($l) + $dealOff($l), 2),
                'deal' => $l->deal_label,
                'dealAmount' => round($dealOff($l), 2),
                'destinationId' => $l->destination_id,
            ])->values()->all(),
            'destinations' => $order->destinations->map(fn ($d) => [
                'id' => $d->id, 'recipient' => $d->recipient, 'phone' => (string) $d->phone, 'email' => (string) $d->email, 'line' => $d->oneLine(),
                'instructions' => $d->instructions, 'shippingFee' => round((float) $d->delivery_fee + (float) $d->delivery_gst, 2), 'status' => self::destinationStatus($order, $d->id),
            ])->values()->all(),
            'subtotal' => round($goods + $discount + $points + $deals, 2),
            'dealsAmount' => $deals,
            'pointsUsed' => (int) $order->points_used,
            'pointsAmount' => $points,
            'tierSavings' => 0,
            'discountPercent' => (float) $order->discount_percent,
            'discountAmount' => $discount,
            'promoCode' => $order->promo_code,
            'ppnAmount' => (float) $order->gst,
            // With its GST, which is part of ppnAmount too.
            'shippingFee' => round((float) $order->delivery_fee + (float) $order->delivery_gst, 2),
            'shippingGst' => (float) $order->delivery_gst,
            'grandTotal' => (float) $order->total,
            'paymentMethod' => $order->payment_method ? (SalesOrderService::PAYMENT_METHODS[$order->payment_method] ?? $order->payment_method) : ($order->channel === 'pos' ? 'Paid at counter' : (string) $order->payment_term_name),
            'deliveryMethod' => $order->channel === 'pos' ? 'Counter sale' : ($order->delivery_method === 'pickup' && Shop::isRetail() ? 'Store pick-up' : CheckoutPricer::DELIVERY_METHODS[$order->delivery_method] ?? 'Delivery'),
            'notes' => $order->notes,
            'createdAt' => $order->created_at?->toIso8601String(),
            'customerReference' => $order->customer_reference,
            'invoices' => $invoices->map(fn ($i) => [
                'number' => $i->number, 'total' => (float) $i->total, 'balance' => $i->balance(), 'dueDate' => $i->due_date?->toDateString(),
                'url' => $staff ? route('sales.invoices.pdf', $i) : Shop::route('api.invoices.pdf', $i),
            ])->values()->all(),
            'receiptUrl' => $order->channel === 'pos' ? route('pos.receipt', $order) : null,
            'adminUrl' => $staff ? route('sales.orders.show', $order) : null,
        ];
    }

    public static function status(SalesOrder $order): string
    {
        return match ($order->status) {
            'pending' => 'Awaiting Approval',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
            'confirmed' => $order->lines->contains(fn ($l) => (float) $l->shipped_base > 0) ? 'Dispatched' : 'Processing',
            default => $order->channel === 'pos' || ($order->deliveryNotes->isNotEmpty() && $order->deliveryNotes->every(fn ($n) => $n->status === 'delivered')) ? 'Completed' : 'Dispatched',
        };
    }

    /** How far the goods for one address of an open or completed order are. */
    private static function destinationStatus(SalesOrder $order, int $destinationId): ?string
    {
        if (! in_array($order->status, ['confirmed', 'completed'], true)) {
            return null;
        }
        $lines = $order->lines->where('destination_id', $destinationId);
        $notes = $order->deliveryNotes->where('destination_id', $destinationId);

        return match (true) {
            $notes->isEmpty() => 'Processing',
            $lines->every(fn ($l) => $l->remainingBase() <= 0) && $notes->every(fn ($n) => $n->status === 'delivered') => 'Delivered',
            default => 'Dispatched',
        };
    }

    public static function customerName(?Customer $customer): string
    {
        return $customer?->name ?? 'Walk-in customer';
    }
}
