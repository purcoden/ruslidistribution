<?php

namespace Tests\Feature\Sales;

use App\Modules\Store\Models\StoreArticle;
use App\Modules\Store\Models\StoreTestimonial;
use App\Support\Enums\Role;
use Database\Seeders\AnaFurnitureCatalogSeeder;
use Database\Seeders\StoreArticleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class StoreContentTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
    }

    private function as(Role $role): void
    {
        $user = $this->userWith(['FURN' => $role]);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company('FURN')->id]);
    }

    private function article(array $over = []): array
    {
        return $over + ['title' => 'Caring for Timber', 'category' => 'Care', 'excerpt' => 'Keep timber looking good.', 'body' => "Dust it.\n\n## Spills\n- Wipe quickly", 'published' => '1'];
    }

    public function test_staff_write_publish_and_delete_articles(): void
    {
        Storage::fake('public');
        $this->as(Role::Sales);
        $this->get(route('settings.content'))->assertOk()->assertSee('Articles');
        $this->post(route('settings.content.articles.store'), $this->article())->assertForbidden();

        $this->as(Role::Administrator);
        $this->post(route('settings.content.articles.store'), $this->article(['cover' => UploadedFile::fake()->image('cover.jpg', 1200, 800)]))
            ->assertRedirect(route('settings.content'));
        $this->post(route('settings.content.articles.store'), $this->article(['published' => '0']))->assertRedirect();

        [$first, $second] = StoreArticle::query()->orderBy('id')->get()->all();
        $this->assertSame(['caring-for-timber', 'caring-for-timber-2'], [$first->slug, $second->slug]);
        $this->assertTrue($first->isPublished());
        $this->assertNull($second->published_at);
        Storage::disk('public')->assertExists($first->cover_path);

        // Saving again keeps the first publish date and the address; removing the cover deletes the file.
        $first->forceFill(['published_at' => $published = now()->subDays(2)->startOfSecond()])->save();
        $this->put(route('settings.content.articles.update', $first), $this->article(['title' => 'Timber Care', 'remove_cover' => '1']))->assertSessionHasNoErrors()->assertRedirect();
        $first->refresh();
        $this->assertSame(['Timber Care', 'caring-for-timber'], [$first->title, $first->slug]);
        Storage::disk('public')->assertDirectoryEmpty('store-content/'.$first->company_id);
        $this->assertTrue($first->published_at->equalTo($published));
        $this->assertNull($first->cover_path);

        $this->post(route('settings.content.articles.store'), ['title' => '', 'published' => '1'])->assertSessionHasErrors(['title', 'excerpt', 'body']);

        $this->put(route('settings.content.articles.update', $second), $this->article(['title' => 'Draft Renamed', 'published' => '0']))->assertRedirect();
        $this->assertSame('draft-renamed', $second->fresh()->slug);

        $this->delete(route('settings.content.articles.destroy', $second))->assertRedirect();
        $this->assertModelMissing($second);

        // Another company's article is out of reach.
        $other = StoreArticle::query()->forceCreate(['company_id' => $this->company('FOOD')->id, 'title' => 'Other', 'slug' => 'other', 'excerpt' => 'x', 'body' => 'x']);
        $this->get(route('settings.content.articles.edit', $other))->assertNotFound();
        $this->delete(route('settings.content.articles.destroy', $other))->assertNotFound();
    }

    public function test_staff_add_and_publish_testimonials(): void
    {
        $this->as(Role::Administrator);
        $product = $this->sku('FURN', 'SOFA-1', ['name' => 'Modern Sofa'])->product;
        $foreign = $this->sku('FOOD', 'RICE-1')->product;

        $this->post(route('settings.content.testimonials.store'), ['name' => 'Sam', 'quote' => 'Lovely sofa.', 'rating' => '5', 'product_id' => $foreign->id, 'published' => '1'])
            ->assertSessionHasErrors('product_id');
        $this->post(route('settings.content.testimonials.store'), ['name' => 'Sam', 'quote' => 'Lovely sofa.', 'rating' => '9', 'published' => '1'])
            ->assertSessionHasErrors('rating');
        $this->post(route('settings.content.testimonials.store'), ['name' => 'Sam', 'location' => 'Hornsby', 'quote' => 'Lovely sofa.', 'rating' => '5', 'product_id' => $product->id, 'published' => '0'])
            ->assertRedirect(route('settings.content'));

        $testimonial = StoreTestimonial::query()->firstOrFail();
        $this->assertFalse($testimonial->published);
        $this->getJson('/ana-furniture/api/session')->assertJsonCount(0, 'content.testimonials');

        $this->get(route('settings.content.testimonials.edit', $testimonial))->assertOk();
        $this->put(route('settings.content.testimonials.update', $testimonial), ['name' => 'Sam', 'quote' => 'Lovely sofa.', 'rating' => '5', 'product_id' => $product->id, 'published' => '1'])->assertRedirect();
        $this->getJson('/ana-furniture/api/session')
            ->assertJsonPath('content.testimonials.0.name', 'Sam')
            ->assertJsonPath('content.testimonials.0.productName', 'Modern Sofa')
            ->assertJsonPath('content.testimonials.0.productId', (string) $product->id);

        $this->delete(route('settings.content.testimonials.destroy', $testimonial))->assertRedirect();
        $this->assertModelMissing($testimonial);
    }

    public function test_the_shop_only_serves_its_own_published_articles(): void
    {
        $furn = $this->company('FURN');
        $make = fn (int $company, string $slug, $at) => StoreArticle::query()->forceCreate(['company_id' => $company, 'title' => ucfirst($slug), 'slug' => $slug, 'excerpt' => 'x', 'body' => str_repeat('word ', 450), 'published_at' => $at]);
        $make($furn->id, 'live', now()->subDay());
        $make($furn->id, 'older', now()->subWeek());
        $make($furn->id, 'draft', null);
        $make($furn->id, 'scheduled', now()->addDay());
        $make($this->company('FOOD')->id, 'food-only', now()->subDay());

        $this->getJson('/ana-furniture/api/articles')->assertOk()
            ->assertJsonPath('articles.*.slug', ['live', 'older'])
            ->assertJsonMissingPath('articles.0.body');
        $this->getJson('/ana-furniture/api/session')->assertJsonPath('content.articles.0.slug', 'live');
        $this->getJson('/ana-furniture/api/articles/live')->assertOk()
            ->assertJsonPath('article.readMinutes', 3)
            ->assertJsonPath('article.body', str_repeat('word ', 450));
        foreach (['draft', 'scheduled', 'food-only'] as $slug) {
            $this->getJson("/ana-furniture/api/articles/{$slug}")->assertNotFound();
        }
    }

    public function test_every_article_of_the_three_shops_gets_a_cover_of_its_own(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $furn = $this->company('FURN');
        // An older demo cover, an article staff changed and hid, and one they wrote themselves.
        $disk->put('store-content/old.jpg', 'old');
        $disk->put('store-content/own.jpg', 'own');
        $make = fn (string $title, string $cover, $at) => StoreArticle::query()->forceCreate(['company_id' => $furn->id, 'title' => $title, 'slug' => Str::slug($title), 'excerpt' => 'x', 'body' => 'Our text', 'cover_path' => $cover, 'published_at' => $at]);
        $edited = $make('Caring for Timber Furniture', 'store-content/old.jpg', null);
        $own = $make('Our New Showroom', 'store-content/own.jpg', now());

        $this->seed(StoreArticleSeeder::class);
        $covers = StoreArticle::query()->orderBy('id')->pluck('cover_path');
        $this->seed(StoreArticleSeeder::class);

        $this->assertCount(13, $covers);
        $this->assertEquals($covers, StoreArticle::query()->orderBy('id')->pluck('cover_path'));
        $this->assertCount(13, $covers->map(fn (string $path) => md5($disk->get($path)))->unique());
        $this->assertSame(['Our text', null], [$edited->fresh()->body, $edited->fresh()->published_at]);
        $disk->assertMissing('store-content/old.jpg');
        $this->assertSame('store-content/own.jpg', $own->fresh()->cover_path);

        foreach (['ana-food' => 4, 'ana-shop' => 3, 'ana-furniture' => 3] as $path => $onHome) {
            $this->getJson("/{$path}/api/session")->assertJsonCount($onHome, 'content.articles');
            $article = $this->getJson("/{$path}/api/articles")->assertOk()->json('articles.0');
            $this->getJson("/{$path}/api/articles/{$article['slug']}")->assertOk()->assertJsonPath('article.title', $article['title']);
        }
    }

    public function test_the_demo_seeder_publishes_guides_but_keeps_sample_testimonials_hidden(): void
    {
        Storage::fake('public');
        $this->seed(AnaFurnitureCatalogSeeder::class);
        $this->seed(AnaFurnitureCatalogSeeder::class);
        $furn = $this->company('FURN');

        $articles = StoreArticle::query()->where('company_id', $furn->id)->get();
        $this->assertCount(4, $articles);
        $this->assertTrue($articles->every(fn ($a) => $a->isPublished() && $a->cover_path && Storage::disk('public')->exists($a->cover_path)));
        $this->assertSame(3, StoreTestimonial::query()->where('company_id', $furn->id)->count());
        $this->assertSame(0, StoreTestimonial::query()->where('published', true)->count());
        $this->getJson('/ana-furniture/api/session')->assertJsonCount(3, 'content.articles')->assertJsonCount(0, 'content.testimonials');
    }
}
