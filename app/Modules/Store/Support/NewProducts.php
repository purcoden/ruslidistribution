<?php

namespace App\Modules\Store\Support;

use App\Modules\Catalog\Models\Product;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Organization\Models\Company;
use App\Modules\Store\Mail\NewProductsMail;
use App\Support\Mail\EmailSettings;
use App\Support\Money;
use Illuminate\Support\Facades\Mail;

/**
 * Tells customers who agreed to news about products that appeared in the web store. Every product is announced once.
 */
final class NewProducts
{
    private const MOST = 12;

    /** @return int how many customers were mailed */
    public static function announce(Company $company): int
    {
        $shop = Shop::forCompany($company->code);
        if ($shop === null) {
            return 0;
        }
        $products = Product::query()->where('company_id', $company->id)->where('active', true)->where('web_visible', true)->where('type', 'stock')->whereNull('announced_at')
            ->with(['category', 'mainPhoto', 'variants'])->orderByDesc('featured')->orderBy('name')->get();
        if ($products->isEmpty()) {
            return 0;
        }

        $sent = 0;
        if (EmailSettings::for($company)->on('products')) {
            $rows = $products->take(self::MOST)->map(fn (Product $p) => self::row($p, $company, $shop))->values()->all();
            foreach (CustomerAccount::query()->where('company_id', $company->id)->where('status', 'active')->whereNotNull('news_consent_at')->lazyById() as $account) {
                Mail::to($account->email)->send(new NewProductsMail($account, $rows, max(0, $products->count() - self::MOST)));
                $sent++;
            }
        }
        // Also when the email is off: switching it on later shouldn't announce last year's products.
        Product::query()->whereKey($products->modelKeys())->toBase()->update(['announced_at' => now()]);

        return $sent;
    }

    /**
     * @return array{name: string, category: string, image: ?string, price: ?string, url: string}
     */
    public static function row(Product $product, Company $company, string $shop): array
    {
        $variant = $product->variants->sortBy('price')->first();
        // Trade prices are only shown after signing in.
        $public = Shop::isRetail($shop) && ($company->prices_include_gst || ! $company->gst_registered) && (float) $variant?->price > 0;
        $photo = $product->photoUrl();

        return [
            'name' => $product->name, 'category' => (string) $product->category?->name, 'image' => $photo ? url($photo) : null,
            'price' => $public ? ($product->variants->pluck('price')->unique()->count() > 1 ? 'From ' : '').Money::format($variant->price) : null,
            'url' => Shop::route('app', [], $shop).'#product/'.($variant?->id ?? ''),
        ];
    }
}
