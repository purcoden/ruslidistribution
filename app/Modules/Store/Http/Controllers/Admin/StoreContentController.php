<?php

namespace App\Modules\Store\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Store\Models\StoreArticle;
use App\Modules\Store\Models\StorePageImage;
use App\Modules\Store\Models\StoreTestimonial;
use App\Modules\Store\Support\PageHeaders;
use App\Modules\Store\Support\Shop;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Articles and customer testimonials shown on the current company's online shop. Nothing shows until it is published.
 */
class StoreContentController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('products.view'), 403);

        $company = $this->context->current();
        $shop = Shop::forCompany($company->code);

        return view('settings.content', [
            'company' => $company,
            'pages' => PageHeaders::pages($shop),
            'pageImages' => $shop ? PageHeaders::for($company->id, $shop) : [],
            'ownImages' => StorePageImage::query()->where('company_id', $company->id)->groupBy('page')->selectRaw('page, count(*) as total')->pluck('total', 'page'),
            'articles' => StoreArticle::query()->where('company_id', $this->context->id())->orderByRaw('published_at is null desc')->orderByDesc('published_at')->orderByDesc('id')->get(),
            'testimonials' => StoreTestimonial::query()->where('company_id', $this->context->id())->with('product:id,name')->orderByDesc('published')->orderBy('sort')->orderByDesc('id')->get(),
            'products' => $this->productOptions(),
            'canUpdate' => $request->user()->can('products.update'),
        ]);
    }

    public function createArticle(Request $request): View
    {
        abort_unless($request->user()->can('products.update'), 403);

        return view('settings.article', ['article' => null]);
    }

    public function storeArticle(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        $article = new StoreArticle;
        $article->company_id = $this->context->id();
        $this->fillArticle($request, $article);
        $this->logger->log(ActivityEvent::StoreContentSaved, "Added the article \"{$article->title}\"".($article->published_at ? ' (published)' : ' (draft)').'.');

        return to_route('settings.content')->with('status', 'Article added.');
    }

    public function editArticle(Request $request, StoreArticle $article): View
    {
        abort_unless($request->user()->can('products.update'), 403);
        abort_unless($article->company_id === $this->context->id(), 404);

        return view('settings.article', ['article' => $article]);
    }

    public function updateArticle(Request $request, StoreArticle $article): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        abort_unless($article->company_id === $this->context->id(), 404);
        $this->fillArticle($request, $article);
        $this->logger->log(ActivityEvent::StoreContentSaved, "Saved the article \"{$article->title}\"".($article->published_at ? '' : ' as a draft').'.');

        return to_route('settings.content')->with('status', 'Article saved.');
    }

    public function destroyArticle(Request $request, StoreArticle $article): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        abort_unless($article->company_id === $this->context->id(), 404);
        $article->delete();
        $this->logger->log(ActivityEvent::StoreContentSaved, "Deleted the article \"{$article->title}\".");

        return to_route('settings.content')->with('status', 'Article deleted.');
    }

    public function storeTestimonial(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        $testimonial = new StoreTestimonial($this->validatedTestimonial($request));
        $testimonial->company_id = $this->context->id();
        $testimonial->save();
        $this->logger->log(ActivityEvent::StoreContentSaved, "Added a testimonial from {$testimonial->name}.");

        return to_route('settings.content')->with('status', 'Testimonial added.');
    }

    public function editTestimonial(Request $request, StoreTestimonial $testimonial): View
    {
        abort_unless($request->user()->can('products.update'), 403);
        abort_unless($testimonial->company_id === $this->context->id(), 404);

        return view('settings.testimonial', ['testimonial' => $testimonial, 'products' => $this->productOptions()]);
    }

    public function updateTestimonial(Request $request, StoreTestimonial $testimonial): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        abort_unless($testimonial->company_id === $this->context->id(), 404);
        $testimonial->update($this->validatedTestimonial($request));
        $this->logger->log(ActivityEvent::StoreContentSaved, "Saved the testimonial from {$testimonial->name}".($testimonial->published ? ' (published)' : ' (hidden)').'.');

        return to_route('settings.content')->with('status', 'Testimonial saved.');
    }

    public function destroyTestimonial(Request $request, StoreTestimonial $testimonial): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        abort_unless($testimonial->company_id === $this->context->id(), 404);
        $testimonial->delete();
        $this->logger->log(ActivityEvent::StoreContentSaved, "Deleted the testimonial from {$testimonial->name}.");

        return to_route('settings.content')->with('status', 'Testimonial deleted.');
    }

    private function fillArticle(Request $request, StoreArticle $article): void
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'category' => ['nullable', 'string', 'max:40'],
            'excerpt' => ['required', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:30000'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'remove_cover' => ['nullable', 'boolean'],
            'published' => ['required', 'boolean'],
        ], ['cover.image' => 'The cover must be an image (JPG, PNG or WebP).']);

        $article->fill([
            'title' => trim($data['title']),
            'category' => filled($data['category'] ?? null) ? trim($data['category']) : null,
            'excerpt' => trim($data['excerpt']),
            'body' => trim($data['body']),
        ]);
        // A published article keeps its address so shared links still work; a draft follows its title.
        if (! $article->exists || ($article->isDirty('title') && $article->getOriginal('published_at') === null)) {
            $article->slug = StoreArticle::uniqueSlug($article->company_id, $article->title, $article->id);
        }
        // Keep the first publish date when it is saved again.
        $article->published_at = $data['published'] ? ($article->published_at ?? now()) : null;

        $old = $article->cover_path;
        if ($request->hasFile('cover')) {
            $article->cover_path = $request->file('cover')->store("store-content/{$article->company_id}", 'public');
        } elseif ($request->boolean('remove_cover')) {
            $article->cover_path = null;
        }
        $article->save();
        if ($old && $old !== $article->cover_path) {
            Storage::disk('public')->delete($old);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedTestimonial(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'location' => ['nullable', 'string', 'max:80'],
            'quote' => ['required', 'string', 'max:600'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('company_id', $this->context->id())],
            'published' => ['required', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [], ['product_id' => 'product']);
        $data['published'] = (bool) $data['published'];
        $data['sort'] = (int) ($data['sort'] ?? 0);

        return $data;
    }

    /**
     * @return array<int, string>
     */
    private function productOptions(): array
    {
        return Product::query()->where('company_id', $this->context->id())->where('active', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
