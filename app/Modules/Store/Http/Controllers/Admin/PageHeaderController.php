<?php

namespace App\Modules\Store\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Store\Models\StorePageImage;
use App\Modules\Store\Support\PageHeaders;
use App\Modules\Store\Support\Shop;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The slideshow behind each page title of the current company's online shop.
 */
class PageHeaderController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function edit(Request $request, string $page): View
    {
        abort_unless($request->user()->can('products.update'), 403);
        $name = $this->pageName($page);

        return view('settings.page-header', [
            'page' => $page,
            'name' => $name,
            'images' => $this->images($page),
            'standard' => PageHeaders::standard($this->shop(), $page),
            'max' => PageHeaders::MAX_IMAGES,
        ]);
    }

    public function store(Request $request, string $page): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        $name = $this->pageName($page);
        $request->validate([
            'images' => ['required', 'array'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=1000'],
        ], [
            'images.required' => 'Choose at least one picture.',
            'images.*.image' => 'Each file must be a picture (JPG, PNG or WebP).',
            'images.*.mimes' => 'Each file must be a picture (JPG, PNG or WebP).',
            'images.*.max' => 'Each picture can be up to 8 MB.',
            'images.*.uploaded' => 'A picture is too large to upload. Try a smaller one.',
            'images.*.dimensions' => 'A picture is too small and would look blurry. Use one at least 1000 pixels wide.',
        ]);

        $images = $this->images($page);
        $files = $request->file('images');
        if ($images->count() + count($files) > PageHeaders::MAX_IMAGES) {
            throw ValidationException::withMessages(['images' => 'A page can have '.PageHeaders::MAX_IMAGES.' pictures. Remove one first.']);
        }
        $sort = (int) $images->max('sort');
        foreach ($files as $file) {
            StorePageImage::query()->create([
                'company_id' => $this->context->id(),
                'page' => $page,
                'path' => $file->store("store-pages/{$this->context->id()}", 'public'),
                'sort' => ++$sort,
            ]);
        }
        $added = count($files);
        $this->logger->log(ActivityEvent::StoreContentSaved, "Added {$added} ".str('picture')->plural($added)." to the title of the {$name} page.");

        return to_route('settings.content.pages.edit', $page)->with('status', $added === 1 ? 'Picture added.' : "{$added} pictures added.");
    }

    public function move(Request $request, StorePageImage $image): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        abort_unless($image->company_id === $this->context->id(), 404);
        $name = $this->pageName($image->page);
        $direction = $request->validate(['direction' => ['required', 'in:earlier,later']])['direction'];

        $ids = $this->images($image->page)->pluck('id')->all();
        $from = array_search($image->id, $ids, true);
        $to = $from + ($direction === 'earlier' ? -1 : 1);
        if (isset($ids[$to])) {
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            foreach ($ids as $i => $id) {
                StorePageImage::query()->whereKey($id)->update(['sort' => $i + 1]);
            }
            $this->logger->log(ActivityEvent::StoreContentSaved, "Changed the picture order on the {$name} page.");
        }

        return to_route('settings.content.pages.edit', $image->page)->with('status', 'Order saved.');
    }

    public function destroy(Request $request, StorePageImage $image): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        abort_unless($image->company_id === $this->context->id(), 404);
        $name = $this->pageName($image->page);
        $image->delete();
        $this->logger->log(ActivityEvent::StoreContentSaved, "Removed a picture from the title of the {$name} page.");

        return to_route('settings.content.pages.edit', $image->page)->with('status', 'Picture removed.');
    }

    private function shop(): ?string
    {
        return Shop::forCompany($this->context->current()?->code);
    }

    /** 404 for a page this company's shop doesn't have. */
    private function pageName(string $page): string
    {
        return PageHeaders::pages($this->shop())[$page] ?? abort(404);
    }

    /** @return Collection<int, StorePageImage> */
    private function images(string $page): Collection
    {
        return StorePageImage::query()->where('company_id', $this->context->id())->where('page', $page)->orderBy('sort')->orderBy('id')->get();
    }
}
