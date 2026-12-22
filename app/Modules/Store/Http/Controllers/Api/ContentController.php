<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Store\Models\StoreArticle;
use App\Modules\Store\Models\StoreTestimonial;
use App\Modules\Store\Support\StorefrontPresenter;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;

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
