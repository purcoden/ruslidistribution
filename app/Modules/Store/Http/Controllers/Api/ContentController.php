<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Store\Models\StoreArticle;
use App\Modules\Store\Models\StoreTestimonial;
use App\Modules\Store\Support\StorefrontPresenter;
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
     * A signed-in shopper shares their experience. It waits, hidden, until staff publish it.
     */
    public function submitTestimonial(Request $request): JsonResponse
    {
        $account = $request->user('customer');
        $data = $request->validate([
            'quote' => ['required', 'string', 'min:10', 'max:600'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'location' => ['nullable', 'string', 'max:80'],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('company_id', $this->context->id())->where('web_visible', true)],
        ], [], ['quote' => 'review', 'product_id' => 'product']);

        // One waiting review at a time, so the list stays manageable.
        if (StoreTestimonial::query()->where('customer_account_id', $account->id)->where('published', false)->exists()) {
            throw ValidationException::withMessages(['quote' => 'Thanks — we already have a review from you waiting to be checked.']);
        }

        $testimonial = new StoreTestimonial([
            'name' => self::displayName($account->name),
            'location' => filled($data['location'] ?? null) ? trim($data['location']) : null,
            'quote' => trim($data['quote']),
            'rating' => (int) $data['rating'],
            'product_id' => $data['product_id'] ?? null,
            'published' => false,
        ]);
        $testimonial->company_id = $this->context->id();
        $testimonial->customer_account_id = $account->id;
        $testimonial->save();

        return response()->json(['message' => 'Thank you! Your review will appear once our team has checked it.'], 201);
    }

    /** "Alex Lee" → "Alex L." */
    private static function displayName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? 'Customer';

        return count($parts) > 1 ? $first.' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.' : $first;
    }

    /**
     * What the home page needs: the latest articles and the published testimonials.
     *
     * @return array<string, mixed>
     */
    public static function homeContent(int $companyId): array
    {
        return [
            'articles' => StoreArticle::query()->where('company_id', $companyId)->published()->latest('published_at')->limit(3)->get()
                ->map(fn (StoreArticle $a) => self::present($a))->values(),
            'testimonials' => StoreTestimonial::query()->where('company_id', $companyId)->where('published', true)->with('product:id,name')
                ->orderBy('sort')->orderByDesc('id')->limit(12)->get()
                ->map(fn (StoreTestimonial $t) => [
                    'id' => $t->id, 'name' => $t->name, 'location' => $t->location, 'quote' => $t->quote, 'rating' => $t->rating,
                    'productId' => $t->product_id ? (string) $t->product_id : null, 'productName' => $t->product?->name,
                ])->values(),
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
            'cover' => $article->cover_path ? StorefrontPresenter::localUrl($article->coverUrl()) : null,
            'publishedAt' => $article->published_at?->toIso8601String(),
            'readMinutes' => $article->readMinutes(),
        ] + ($withBody ? ['body' => $article->body] : []);
    }
}
