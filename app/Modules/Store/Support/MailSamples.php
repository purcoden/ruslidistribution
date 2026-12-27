<?php

namespace App\Modules\Store\Support;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Inventory\Mail\StockAlertMail;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Mail\InvoiceMail;
use App\Modules\Sales\Mail\OrderReceivedMail;
use App\Modules\Sales\Mail\PaymentReminderMail;
use App\Modules\Sales\Mail\RefundMail;
use App\Modules\Sales\Mail\TierUpMail;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Models\RefundRequest;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderDestination;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Support\OrderPricer;
use App\Modules\Store\Mail\NewProductsMail;
use App\Support\Mail\CompanyMail;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

/**
 * Example emails for the settings page: the company's own products with a made-up customer. Nothing is saved.
 */
final class MailSamples
{
    public static function make(string $kind, Company $company): CompanyMail
    {
        return match ($kind) {
            'order' => new OrderReceivedMail(self::order($company)),
            'invoice' => new InvoiceMail(self::invoice($company, 'INV-SAMPLE', 7)),
            'reminder' => new PaymentReminderMail(new Collection([self::invoice($company, 'INV-SAMPLE', -4)])),
            'refund' => self::refund($company),
            'tier' => self::tier($company),
            'products' => self::products($company),
            'stock' => new StockAlertMail($company, self::variants($company)->take(3)->values()->map(fn (ProductVariant $v, $i) => (object) [
                'variant_id' => $v->id, 'name' => $v->product->name, 'sku' => $v->sku, 'unit' => $v->product->units->first()?->name ?? 'units', 'location' => 'Main warehouse',
                'on_hand' => [0.0, 4.0, 260.0][$i], 'min' => 10.0, 'max' => 200.0, 'state' => ['out', 'low', 'over'][$i],
            ])),
        };
    }

    /** @return BaseCollection<int, ProductVariant> */
    private static function variants(Company $company): BaseCollection
    {
        return ProductVariant::query()->where('company_id', $company->id)->whereHas('product', fn ($q) => $q->where('type', 'stock')->where('active', true))
            ->with(['product.units', 'product.taxCode'])->orderBy('id')->limit(3)->get();
    }

    private static function customer(): Customer
    {
        return new Customer(['type' => 'individual', 'name' => 'Sample Customer', 'contact_name' => 'Sam', 'email' => 'you@example.com', 'phone' => '0400 000 000']);
    }

    /** @return array{0: list<array<string, mixed>>, 1: array{net: float, gst: float, total: float}} */
    private static function lines(Company $company): array
    {
        $lines = self::variants($company)->take(2)->values()->map(function (ProductVariant $v, $i) use ($company) {
            $rate = $company->gst_registered ? (float) ($v->product->taxCode?->rate ?? 0) : 0.0;
            $price = (float) $v->price ?: 10.0;

            return ['sku' => $v->sku, 'description' => $v->product->name, 'unit_name' => $v->product->units->first()?->name ?? 'each', 'unit_factor' => 1, 'quantity' => 2 - $i, 'quantity_base' => 2 - $i,
                'unit_price' => $price, 'tax_rate' => $rate, 'points_discount' => 0, 'deal_discount' => 0, 'deal_label' => null, 'sort' => $i] + OrderPricer::amounts(2 - $i, $price, $rate, (bool) $company->prices_include_gst);
        })->all();

        return [$lines, ['net' => array_sum(array_column($lines, 'net')), 'gst' => array_sum(array_column($lines, 'gst')), 'total' => array_sum(array_column($lines, 'total'))]];
    }

    private static function order(Company $company): SalesOrder
    {
        [$lines, $sum] = self::lines($company);
        $order = (new SalesOrder)->forceFill([
            'company_id' => $company->id, 'number' => 'SO-SAMPLE', 'status' => 'confirmed', 'channel' => 'web', 'order_date' => today(), 'delivery_method' => 'delivery', 'pay_first' => true,
            'payment_method' => $company->isWholesale() ? 'prepaid' : 'bank_transfer', 'delivery_fee' => 0, 'delivery_gst' => 0, 'subtotal' => $sum['net'], 'gst' => $sum['gst'], 'total' => $sum['total'],
        ]);
        $to = (new SalesOrderDestination)->forceFill(['recipient' => 'Sample Customer', 'phone' => '0400 000 000', 'address_line' => '1 Example Street', 'suburb' => 'Sydney', 'state' => 'NSW', 'postcode' => '2000']);

        return $order->setRelations([
            'company' => $company, 'customer' => self::customer(), 'lines' => new Collection(array_map(fn ($l) => (new SalesOrderLine)->forceFill($l), $lines)),
            'destinations' => new Collection([$to]), 'payments' => new Collection, 'invoices' => new Collection,
        ]);
    }

    private static function invoice(Company $company, string $number, int $dueIn): Invoice
    {
        [$lines, $sum] = self::lines($company);

        return (new Invoice)->forceFill([
            'company_id' => $company->id, 'number' => $number, 'type' => 'invoice', 'invoice_date' => today()->addDays($dueIn - 7), 'due_date' => today()->addDays($dueIn), 'customer_name' => 'Sample Customer',
            'delivery_address' => '1 Example Street, Sydney NSW 2000', 'subtotal' => $sum['net'], 'gst' => $sum['gst'], 'total' => $sum['total'], 'amount_paid' => 0, 'amount_credited' => 0,
        ])->setRelations([
            'company' => $company, 'customer' => self::customer(), 'order' => null, 'original' => null, 'lines' => new Collection(array_map(fn ($l) => (new InvoiceLine)->forceFill($l), $lines)),
        ]);
    }

    private static function refund(Company $company): RefundMail
    {
        $total = self::lines($company)[1]['total'];
        $refund = (new RefundRequest)->forceFill(['company_id' => $company->id, 'number' => 'RF-SAMPLE', 'reason' => 'damaged', 'status' => 'refunded', 'method' => 'bank_transfer', 'credited' => $total, 'paid_back' => $total]);

        return new RefundMail($refund->setRelations(['company' => $company, 'customer' => self::customer(), 'order' => self::order($company), 'lines' => new Collection]), 'refunded');
    }

    /** The company's highest level, as it is set up now. */
    private static function tier(Company $company): TierUpMail
    {
        $level = PriceLevel::query()->where('company_id', $company->id)->where('active', true)->orderByDesc('sort')->orderByDesc('id')->first()
            ?? new PriceLevel(['name' => 'Level 2', 'discount_percent' => 5]);
        $profile = (new CustomerProfile(['company_id' => $company->id]))->setRelation('company', $company)->setRelation('customer', self::customer());

        return new TierUpMail($profile, $level, $level->prices()->distinct()->count('variant_id'));
    }

    private static function products(Company $company): NewProductsMail
    {
        $shop = Shop::forCompany($company->code) ?? Shop::FOOD;
        $rows = Product::query()->where('company_id', $company->id)->where('active', true)->where('web_visible', true)->where('type', 'stock')->with(['category', 'mainPhoto', 'variants'])
            ->latest('id')->limit(4)->get()->map(fn (Product $p) => NewProducts::row($p, $company, $shop))->values()->all();

        return new NewProductsMail((new CustomerAccount)->forceFill(['name' => 'Sam', 'email' => 'you@example.com', 'company_id' => $company->id])->setRelation('company', $company), $rows);
    }
}
