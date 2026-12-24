<?php

namespace Tests\Feature\Sales;

use App\Modules\Store\Models\StoreTestimonial;
use Database\Seeders\StoreTestimonialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class StoreTestimonialSeederTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private string $file;

    private ?string $backup = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->file = database_path('seeders/data/testimonials.json');
        if (is_file($this->file)) {
            $this->backup = (string) file_get_contents($this->file);
            unlink($this->file);
        }
    }

    protected function tearDown(): void
    {
        is_file($this->file) && unlink($this->file);
        if ($this->backup !== null) {
            file_put_contents($this->file, $this->backup);
        }
        parent::tearDown();
    }

    public function test_without_a_file_it_adds_labelled_previews_only_locally(): void
    {
        $this->app['env'] = 'production';
        app(StoreTestimonialSeeder::class)->run();
        $this->assertSame(0, StoreTestimonial::query()->count());

        $this->app['env'] = 'local';
        $this->seed(StoreTestimonialSeeder::class);
        $this->seed(StoreTestimonialSeeder::class);
        $this->assertSame(6, StoreTestimonial::query()->where('name', StoreTestimonialSeeder::DEMO_NAME)->where('published', true)->count());
        $this->getJson('/ana-shop/api/session')->assertJsonCount(3, 'content.testimonials')
            ->assertJsonPath('content.testimonials.0.name', 'Demo review');
    }

    public function test_it_imports_real_reviews_and_replaces_the_previews(): void
    {
        $this->app['env'] = 'local';
        $this->seed(StoreTestimonialSeeder::class);
        $sofa = $this->sku('FURN', 'SOFA-1', ['name' => 'Modern Sofa', 'web_visible' => true, 'active' => true]);

        file_put_contents($this->file, json_encode([
            'furniture' => [
                ['name' => 'Jo K.', 'location' => 'Hornsby NSW', 'quote' => 'The sofa arrived on time and looks great.', 'rating' => 5, 'product' => 'SOFA-1'],
                ['name' => 'Hidden', 'quote' => 'Not ready to show this one yet.', 'published' => false],
                ['name' => 'Bad', 'quote' => 'Short', 'rating' => 9],
            ],
        ]));
        $this->seed(StoreTestimonialSeeder::class);
        $this->seed(StoreTestimonialSeeder::class);

        $furn = StoreTestimonial::query()->where('company_id', $this->company('FURN')->id)->orderBy('sort')->get();
        $this->assertSame(['Jo K.', 'Hidden'], $furn->pluck('name')->all(), 'Imported once, invalid rows skipped, previews removed.');
        $this->assertSame([true, false], $furn->pluck('published')->all());
        $this->assertSame($sofa->product_id, $furn[0]->product_id);
        $this->getJson('/ana-furniture/api/session')->assertJsonCount(1, 'content.testimonials')->assertJsonPath('content.testimonials.0.name', 'Jo K.');

        // ANA Shop had no reviews in the file, so its previews stay.
        $this->assertSame(3, StoreTestimonial::query()->where('company_id', $this->company('SHOP')->id)->count());
    }
}
