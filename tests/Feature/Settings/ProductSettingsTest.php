<?php

namespace Tests\Feature\Settings;

use App\Modules\Catalog\Models\Product;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class ProductSettingsTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $this->actingAs($this->userWith(['FURN' => Role::Administrator]));
    }

    public function test_expiry_tracking_default_applies_to_new_products(): void
    {
        $furn = $this->company('FURN');
        $this->assertFalse($furn->track_expiry_default);
        $this->assertTrue($this->company('FOOD')->track_expiry_default);

        $this->put(route('settings.company.products'), ['track_expiry_default' => '1'])->assertSessionHasNoErrors();

        $this->assertTrue($furn->refresh()->track_expiry_default);
        $this->assertTrue($this->get(route('products.create'))->viewData('state')['trackExpiry']);
        $this->assertDatabaseHas('activity_logs', ['event' => 'company.updated']);
    }

    public function test_prices_include_gst_is_locked_once_products_have_prices(): void
    {
        $furn = $this->company('FURN');
        $before = $furn->prices_include_gst;

        $product = Product::query()->forceCreate(['company_id' => $furn->id, 'name' => 'Chair', 'tax_code_id' => $furn->taxCodes()->value('id')]);
        $product->variants()->forceCreate(['company_id' => $furn->id, 'sku' => 'CH-1', 'price' => 10]);

        $this->get(route('settings.company'))->assertSee('Locked because products already have prices');
        $this->put(route('settings.company.gst'), ['gst_registered' => '1', 'prices_include_gst' => $before ? '0' : '1'])->assertSessionHasErrors('prices_include_gst');
        $this->put(route('settings.company.gst'), ['gst_registered' => '1', 'prices_include_gst' => $before ? '1' : '0'])->assertSessionHasNoErrors();
        $this->assertSame($before, $furn->refresh()->prices_include_gst);
    }
}
