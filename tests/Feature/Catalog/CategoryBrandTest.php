<?php

namespace Tests\Feature\Catalog;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CategoryBrandTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]));
    }

    public function test_categories_go_two_levels_deep(): void
    {
        $this->post(route('categories.store'), ['name' => 'Rice'])->assertSessionHasNoErrors();
        $rice = ProductCategory::query()->sole();
        $this->post(route('categories.store'), ['name' => 'Basmati', 'parent_id' => $rice->id])->assertSessionHasNoErrors();
        $basmati = ProductCategory::query()->where('name', 'Basmati')->sole();

        $this->assertSame('Rice › Basmati', $basmati->fullName());
        $this->post(route('categories.store'), ['name' => 'Too deep', 'parent_id' => $basmati->id])->assertSessionHasErrors('parent_id');
        $this->post(route('categories.store'), ['name' => 'Rice'])->assertSessionHasErrors('name');
        $this->put(route('categories.update', $rice), ['name' => 'Rice', 'parent_id' => $rice->id])->assertSessionHasErrors('parent_id');

        $this->get(route('categories.index'))->assertOk()->assertSee('Basmati');
    }

    public function test_a_category_in_use_cannot_be_deleted(): void
    {
        $shop = $this->company('SHOP');
        $category = ProductCategory::query()->forceCreate(['company_id' => $shop->id, 'name' => 'Rice']);
        $product = Product::query()->forceCreate(['company_id' => $shop->id, 'name' => 'Rice', 'tax_code_id' => $shop->taxCodes()->value('id'), 'category_id' => $category->id]);

        $this->delete(route('categories.destroy', $category))->assertSessionHasErrors('category');
        $product->delete();
        $this->delete(route('categories.destroy', $category))->assertSessionHasNoErrors();
        $this->assertModelMissing($category);
    }

    public function test_brands_are_unique_per_company(): void
    {
        $this->post(route('brands.store'), ['name' => 'Sunrice'])->assertSessionHasNoErrors();
        $this->post(route('brands.store'), ['name' => 'Sunrice'])->assertSessionHasErrors('name');

        $this->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);
        $this->post(route('brands.store'), ['name' => 'Sunrice'])->assertSessionHasNoErrors();
        $this->assertSame(2, Brand::query()->count());
    }

    public function test_categories_and_brands_of_another_company_are_not_found(): void
    {
        $food = $this->company('FOOD');
        $category = ProductCategory::query()->forceCreate(['company_id' => $food->id, 'name' => 'Food']);
        $brand = Brand::query()->forceCreate(['company_id' => $food->id, 'name' => 'Food brand']);

        $this->put(route('categories.update', $category), ['name' => 'Hijack'])->assertNotFound();
        $this->delete(route('categories.destroy', $category))->assertNotFound();
        $this->put(route('brands.update', $brand), ['name' => 'Hijack'])->assertNotFound();
        $this->delete(route('brands.destroy', $brand))->assertNotFound();
    }
}
