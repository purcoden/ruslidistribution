<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Store\Models\StoreArticle;
use App\Modules\Store\Models\StoreTestimonial;
use App\Modules\Store\Support\Shop;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Published articles and testimonials of the shop's company.
 */
class ContentController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function articles(): JsonResponse
    {
        $articles = StoreArticle::query()->where('company_id', $this->context->id())->published()->latest('published_at')->limit(60)->get();

        return response()->json(['articles' => $articles->map(fn (StoreArticle $a) => self::present($a))->values()]);
    }

    public function article(string $slug): JsonResponse
    {
        $article = StoreArticle::query()->where('company_id', $this->context->id())->published()->where('slug', $slug)->firstOrFail();

        return response()->json(['article' => self::present($article, true)]);
    }

    /**
     * Published reviews of one product, newest first, with the average rating.
     */
    public function productReviews(int $product): JsonResponse
    {
        $query = StoreTestimonial::query()->where('company_id', $this->context->id())->where('product_id', $product)->where('published', true);
        $count = (clone $query)->count();

        return response()->json([
            'average' => $count ? round((float) (clone $query)->whereNotNull('rating')->avg('rating'), 1) : null,
            'count' => $count,
            'reviews' => $query->with('product.mainPhoto')->latest()->limit(30)->get()->map(fn (StoreTestimonial $t) => self::review($t))->values(),
        ]);
    }

    /**
     * A signed-in shopper reviews a product. It waits, hidden, until staff publish it, and is marked "Verified buyer"
     * when they have a confirmed or completed order with that product.
     */
    public function submitTestimonial(Request $request): JsonResponse
    {
        $account = $request->user('customer');
        $data = $request->validate([
            'quote' => ['required', 'string', 'min:10', 'max:600'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'location' => ['nullable', 'string', 'max:80'],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('company_id', $this->context->id())->where('web_visible', true)],
        ], ['product_id.required' => 'Choose the product you are reviewing.'], ['quote' => 'review', 'product_id' => 'product']);

        // One review per product from each shopper.
        if (StoreTestimonial::query()->where('customer_account_id', $account->id)->where('product_id', $data['product_id'])->exists()) {
            throw ValidationException::withMessages(['product_id' => 'You have already reviewed this product. Thank you!']);
        }

        $testimonial = new StoreTestimonial([
            'name' => self::displayName($account->name),
            'location' => filled($data['location'] ?? null) ? trim($data['location']) : null,
            'quote' => trim($data['quote']),
            'rating' => (int) $data['rating'],
            'product_id' => (int) $data['product_id'],
            'published' => false,
        ]);
        $testimonial->company_id = $this->context->id();
        $testimonial->customer_account_id = $account->id;
        $testimonial->verified_purchase = $account->customer_id !== null && SalesOrder::query()
            ->where('company_id', $this->context->id())->where('customer_id', $account->customer_id)->whereIn('status', ['confirmed', 'completed'])
            ->whereHas('lines.variant', fn ($q) => $q->where('product_id', $data['product_id']))->exists();
        $testimonial->save();

        return response()->json(['message' => 'Thank you! Your review will appear once our team has checked it.'], 201);
    }

    /** @return array<string, mixed> */
    private static function review(StoreTestimonial $t): array
    {
        $product = $t->product?->web_visible && $t->product->active ? $t->product : null;

        return [
            'id' => $t->id, 'name' => $t->name, 'location' => $t->location, 'quote' => $t->quote, 'rating' => $t->rating,
            'verified' => (bool) $t->verified_purchase, 'date' => $t->created_at?->toDateString(),
            'productId' => $product ? (string) $product->id : null, 'productName' => $product?->name,
            'productImage' => $product?->photoUrl(),
        ];
    }

    /** "Alex Lee" → "Alex L." */
    private static function displayName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? 'Customer';

        return count($parts) > 1 ? $first.' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.' : $first;
    }

    /**
     * What the home page needs: the latest articles and the published reviews, those about a product first.
     *
     * @return array<string, mixed>
     */
    public static function homeContent(int $companyId): array
    {
        $rated = StoreTestimonial::query()->where('company_id', $companyId)->where('published', true)->whereNotNull('rating');

        return [
            // Over every published review, not only the ones listed below.
            'reviewSummary' => ['count' => $count = (clone $rated)->count(), 'average' => $count ? round((float) $rated->avg('rating'), 1) : null],
            'articles' => StoreArticle::query()->where('company_id', $companyId)->published()->latest('published_at')
                // One row of the home page: three across in the retail shops, four in ANA Food.
                ->limit(Shop::isRetail() ? 3 : 4)->get()
                ->map(fn (StoreArticle $a) => self::present($a))->values(),
            'testimonials' => StoreTestimonial::query()->where('company_id', $companyId)->where('published', true)->with('product.mainPhoto')
                ->orderByRaw('product_id is null')->orderBy('sort')->orderByDesc('id')->limit(12)->get()
                ->map(fn (StoreTestimonial $t) => self::review($t))->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(StoreArticle $article, bool $withBody = false): array
    {
        return [
            'slug' => $article->slug,
            'title' => $article->title,
            'category' => $article->category,
            'excerpt' => $article->excerpt,
            'cover' => $article->coverUrl(),
            'publishedAt' => $article->published_at?->toIso8601String(),
            'readMinutes' => $article->readMinutes(),
        ] + ($withBody ? ['body' => $article->body] : []);
    }
}
