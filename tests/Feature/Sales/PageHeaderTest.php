<?php

namespace Tests\Feature\Sales;

use App\Modules\Store\Models\StorePageImage;
use App\Modules\Store\Support\PageHeaders;
use App\Modules\Store\Support\Shop;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PageHeaderTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        Storage::fake('public');
    }

    private function as(Role $role, string $company = 'FURN'): void
    {
        $this->actingAs($this->userWith([$company => $role]))->post(route('company.switch'), ['company_id' => $this->company($company)->id]);
    }

    private function add(string $page, int $count = 1, int $width = 1600)
    {
        return $this->post(route('settings.content.pages.store', $page), ['images' => array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", $width, 700), range(1, $count))]);
    }

    private function urls(string $shop, string $page): array
    {
        return $this->getJson("/{$shop}/api/session")->assertOk()->json("shop.pageImages.{$page}");
    }

    public function test_every_page_has_standard_pictures_that_exist(): void
    {
        foreach ([Shop::FOOD => 'ana-food', Shop::FURNITURE => 'ana-furniture', Shop::GROCERY => 'ana-shop'] as $shop => $path) {
            $images = $this->getJson("/{$path}/api/session")->assertOk()->json('shop.pageImages');
            $this->assertSame(array_keys(PageHeaders::pages($shop)), array_keys($images));
            foreach ($images as $urls) {
                $this->assertNotEmpty($urls);
                foreach ($urls as $url) {
                    $this->assertFileExists(public_path($url));
                }
            }
        }
    }

    public function test_staff_set_order_and_remove_the_pictures_of_a_page(): void
    {
        $this->as(Role::Administrator);
        $standard = $this->urls('ana-furniture', 'about');
        $contact = $this->urls('ana-furniture', 'contact');
        $this->get(route('settings.content'))->assertOk()->assertSee('Page title pictures')->assertSee('Standard pictures');

        $this->add('about', 2)->assertSessionHasNoErrors()->assertRedirect(route('settings.content.pages.edit', 'about'));
        [$first, $second] = StorePageImage::query()->orderBy('sort')->get()->all();
        Storage::disk('public')->assertExists([$first->path, $second->path]);
        $this->assertSame([$first->url(), $second->url()], $this->urls('ana-furniture', 'about'));
        // Only that page of that shop changes.
        $this->assertSame($contact, $this->urls('ana-furniture', 'contact'));
        $this->assertStringContainsString('/grocery/', $this->urls('ana-shop', 'about')[0]);
        $this->get(route('settings.content.pages.edit', 'about'))->assertOk()->assertSee('2 of 6')->assertSee($first->url());

        $this->patch(route('settings.content.page-images.move', $second), ['direction' => 'earlier'])->assertRedirect();
        $this->assertSame([$second->url(), $first->url()], $this->urls('ana-furniture', 'about'));
        $this->patch(route('settings.content.page-images.move', $second), ['direction' => 'earlier'])->assertRedirect();
        $this->assertSame([$second->url(), $first->url()], $this->urls('ana-furniture', 'about'));

        $this->delete(route('settings.content.page-images.destroy', $first))->assertRedirect();
        $this->delete(route('settings.content.page-images.destroy', $second))->assertRedirect();
        Storage::disk('public')->assertMissing([$first->path, $second->path]);
        $this->assertSame($standard, $this->urls('ana-furniture', 'about'));
        $this->assertDatabaseHas('activity_logs', ['description' => 'Added 2 pictures to the title of the About page.']);
    }

    public function test_pictures_are_checked_before_they_are_saved(): void
    {
        $this->as(Role::Administrator);
        $this->post(route('settings.content.pages.store', 'about'), [])->assertSessionHasErrors('images');
        $this->post(route('settings.content.pages.store', 'about'), ['images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('images.0');
        $this->add('about', 1, 640)->assertSessionHasErrors('images.0');
        $this->add('about', 7)->assertSessionHasErrors('images');
        $this->add('about', 5)->assertSessionHasNoErrors();
        $this->add('about', 2)->assertSessionHasErrors('images');
        $this->assertSame(5, StorePageImage::query()->count());

        // ANA Food's pages differ from the retail shops'.
        $this->add('orders')->assertNotFound();
        $this->get(route('settings.content.pages.edit', 'nothing'))->assertNotFound();
    }

    public function test_only_staff_who_manage_that_company_can_change_them(): void
    {
        $foreign = StorePageImage::query()->create(['company_id' => $this->company('FOOD')->id, 'page' => 'about', 'path' => 'store-pages/x.jpg']);
        $this->as(Role::Sales);
        $this->get(route('settings.content'))->assertOk()->assertDontSee(route('settings.content.pages.edit', 'about'));
        $this->get(route('settings.content.pages.edit', 'about'))->assertForbidden();
        $this->add('about')->assertForbidden();

        $this->as(Role::Administrator);
        $this->patch(route('settings.content.page-images.move', $foreign), ['direction' => 'later'])->assertNotFound();
        $this->delete(route('settings.content.page-images.destroy', $foreign))->assertNotFound();
        $this->assertModelExists($foreign);

        $this->as(Role::Administrator, 'FOOD');
        $this->add('orders')->assertSessionHasNoErrors();
        $this->assertCount(1, $this->urls('ana-food', 'orders'));
    }
}
