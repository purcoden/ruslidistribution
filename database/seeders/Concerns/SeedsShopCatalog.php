<?php

namespace Database\Seeders\Concerns;

use App\Modules\Catalog\Models\Product;
use App\Modules\Organization\Models\Company;
use App\Modules\Store\Models\StoreArticle;
use App\Modules\Store\Models\StoreTestimonial;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Shared by the retail shop demo seeders: photos from database/seeders/{photoDir} (main photo plus gallery photos),
 * demo sales, published guides and hidden sample testimonials.
 */
trait SeedsShopCatalog
{
    abstract protected function photoDir(): string;

    protected function upload(string $photo): ?UploadedFile
    {
        $path = database_path("seeders/{$this->photoDir()}/{$photo}.jpg");
        if (! is_file($path)) {
            return null;
        }
        // Work on a copy: the saver moves the upload into storage.
        $copy = tempnam(sys_get_temp_dir(), 'shop');
        copy($path, $copy);

        return new UploadedFile($copy, basename($photo).'.jpg', 'image/jpeg', null, true);
    }

    /**
     * The product photo first, then up to two more of a similar item for the gallery.
     *
     * @return list<UploadedFile>
     */
    protected function photos(string $photo): array
    {
        return array_values(array_filter([$this->upload($photo), $this->upload("gallery/{$photo}-2"), $this->upload("gallery/{$photo}-3")]));
    }

    protected function refreshPhotos(Product $product, string $photo): bool
    {
        return $this->replacePhotos($product, $this->photos($photo));
    }

    /**
     * @param  list<UploadedFile>  $files  the main photo first
     */
    protected function replacePhotos(Product $product, array $files): bool
    {
        if (! $files) {
            return false;
        }

        return DB::transaction(function () use ($product, $files) {
            $product->photos()->get()->each->delete();
            $paths = [];
            foreach ($files as $i => $file) {
                $paths[] = $path = $file->store("products/{$product->company_id}", 'public');
                $product->photos()->create(['path' => $path, 'sort' => $i + 1]);
            }

            return collect($paths)->every(fn ($path) => Storage::disk('public')->exists($path));
        });
    }

    /**
     * Puts a demo product on sale for 30 days, so the promo page has something to show. A sale staff ended comes
     * back only if the seeder runs again.
     *
     * @param  array<string, int>  $sales  product name => % off
     */
    protected function demoSale(Product $product, array $sales): void
    {
        $percent = $sales[$product->name] ?? null;
        if ($percent === null || $product->sale_percent !== null) {
            return;
        }
        $product->forceFill(['sale_percent' => $percent, 'sale_starts_on' => null, 'sale_ends_on' => today()->addDays(30)])->save();
    }

    /**
     * Published guides for the Articles section, and hidden sample testimonials that show staff the format: only
     * publish testimonials with a real customer's words.
     *
     * @param  list<array{title: string, category: string, excerpt: string, cover: string, body: string}>  $articles
     */
    protected function seedContent(Company $company, array $articles): void
    {
        $added = 0;
        foreach ($articles as $i => $row) {
            if (StoreArticle::query()->where('company_id', $company->id)->where('title', $row['title'])->exists()) {
                continue;
            }
            $article = new StoreArticle(['title' => $row['title'], 'slug' => StoreArticle::uniqueSlug($company->id, $row['title']), 'category' => $row['category'], 'excerpt' => $row['excerpt'], 'body' => $row['body']]);
            $article->company_id = $company->id;
            $article->published_at = now()->subDays(3 + $i * 9);
            $article->cover_path = $this->upload($row['cover'])?->store("store-content/{$company->id}", 'public');
            $article->save();
            $added++;
        }

        $samples = 0;
        if (! StoreTestimonial::query()->where('company_id', $company->id)->exists()) {
            foreach ([
                ['Write the customer\'s own words here, then turn on “Show on the shop”.', 5],
                ['Ask happy customers if you may quote them, and how they\'d like to be named.', 5],
                ['Link the product they bought so shoppers can open it from the review.', 4],
            ] as $sort => [$quote, $rating]) {
                $testimonial = new StoreTestimonial(['name' => 'Sample review', 'location' => 'Replace with a real customer', 'quote' => $quote, 'rating' => $rating, 'published' => false, 'sort' => $sort]);
                $testimonial->company_id = $company->id;
                $testimonial->save();
                $samples++;
            }
        }

        $this->command?->info("Web content: {$added} articles published, {$samples} hidden sample testimonials added.");
    }
}
