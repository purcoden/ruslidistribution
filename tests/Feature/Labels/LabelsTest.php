<?php

namespace Tests\Feature\Labels;

use App\Models\User;
use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Labels\Models\LabelReprint;
use App\Modules\Labels\Models\LabelTemplate;
use App\Modules\Labels\Support\BarcodeSymbol;
use App\Modules\Labels\Support\LabelSheet;
use App\Modules\Labels\Support\LabelText;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class LabelsTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $rice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $this->rice = $this->sku('SHOP', 'RICE', ['name' => 'Jasmine rice', 'track_expiry' => true], ['price' => 12, 'content_quantity' => 5, 'content_unit' => 'kg']);
        $this->rice->product->units()->create(['name' => 'Carton', 'factor' => 4, 'sort' => 1]);
        $this->rice->barcodes()->create(['company_id' => $this->rice->company_id, 'unit_id' => $this->rice->product->units()->where('factor', 1)->value('id'), 'code' => '9300000000019']);
    }

    private function as(Role $role, string $company = 'SHOP'): User
    {
        $user = $this->userWith([$company => $role]);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company($company)->id]);

        return $user;
    }

    private function template(string $kind): LabelTemplate
    {
        LabelTemplate::ensureDefaults($this->company('SHOP')->id);

        return LabelTemplate::query()->where('company_id', $this->company('SHOP')->id)->where('kind', $kind)->firstOrFail();
    }

    private function variant(): ProductVariant
    {
        return ProductVariant::query()->with(['product.units', 'product.taxCode', 'barcodes'])->findOrFail($this->rice->id);
    }

    public function test_retail_barcodes_keep_their_symbology_and_others_use_code_128(): void
    {
        $this->assertSame('EAN-13', BarcodeSymbol::for('9300000000019')->type);
        $this->assertSame(95, BarcodeSymbol::for('9300000000019')->modules);
        $this->assertSame('Code 128', BarcodeSymbol::for('9300000000017')->type, 'A wrong check digit is printed as Code 128.');
        $this->assertSame('Code 128', BarcodeSymbol::for('A-01-03')->type);
        $this->assertNull(BarcodeSymbol::for(''));
    }

    public function test_shelf_label_shows_the_price_with_gst_and_a_unit_price(): void
    {
        $company = $this->company('SHOP');
        $company->update(['gst_registered' => true, 'prices_include_gst' => false]);
        $this->rice->product->update(['tax_code_id' => $company->taxCodes()->where('rate', 10)->value('id')]);

        $sheet = new LabelSheet($this->template('shelf'), $company->fresh());
        $sheet->addItem($this->variant(), null, null, 2);
        [$label] = $sheet->labels();

        $this->assertSame(2, $sheet->count());
        $this->assertSame('$13.20', $label['price']);
        $this->assertSame('$2.64 per kg', $label['unit_price']);
        $this->assertSame('9300000000019', $label['symbol']->code);

        // A carton: price for the carton, and the base unit's barcode when the carton has none.
        $sheet = new LabelSheet($this->template('shelf'), $company->fresh());
        $variant = $this->variant();
        $sheet->addItem($variant, $variant->product->units->firstWhere('name', 'Carton'), null, 1);
        $this->assertSame('$52.80', $sheet->labels()[0]['price']);
        $this->assertSame('Carton · 4 Pcs', $sheet->labels()[0]['pack']);
    }

    public function test_long_names_wrap_shrink_or_shorten_to_fit_and_the_size_is_not_repeated(): void
    {
        $name = 'Bangka White Peppercorns — 600g';

        $this->assertSame(['name_lines' => [$name], 'name_size' => 9.5], LabelText::fit($name, 400, 9.5, 2));
        $this->assertSame(['Bangka White Peppercorns —', '600g'], LabelText::fit($name, 167, 9.5, 2)['name_lines']);
        $this->assertSame(['Bangka White', 'Peppercorns — 600g'], LabelText::fit($name, 125, 9.5, 2)['name_lines']);

        $fit = LabelText::fit($name, 90, 6, 1);
        $this->assertSame(5.0, $fit['name_size'], 'Shrinks to the smallest size first.');
        $this->assertCount(1, $fit['name_lines']);
        $this->assertStringEndsWith('…', $fit['name_lines'][0]);

        $this->rice->product->update(['name' => 'Jasmine rice 5kg']);
        $sheet = new LabelSheet($this->template('shelf'), $this->company('SHOP'));
        $sheet->addItem($this->variant(), null, null, 1);
        $this->assertSame('', $sheet->labels()[0]['detail'], '"5 kg" is already in the name.');
        $this->assertNotEmpty($sheet->pdf()->output());
    }

    public function test_item_stickers_have_no_price_unless_the_template_asks_and_show_the_batch(): void
    {
        $company = $this->company('SHOP');
        $batch = StockBatch::query()->create(['company_id' => $company->id, 'variant_id' => $this->rice->id, 'batch_number' => 'EXP-20270301', 'expiry_date' => '2027-03-01']);
        $template = $this->template('item');

        $sheet = new LabelSheet($template, $company);
        $sheet->addItem($this->variant(), null, $batch, 1);
        $this->assertNull($sheet->labels()[0]['price']);
        $this->assertSame('Exp 1 Mar 2027', $sheet->labels()[0]['batch']);

        $template->update(['show_price' => true]);
        $sheet = new LabelSheet($template, $company);
        $sheet->addItem($this->variant(), null, null, 1);
        $this->assertSame('$12.00', $sheet->labels()[0]['price']);
    }

    public function test_warehouse_prints_a_pdf_and_it_is_logged(): void
    {
        $this->as(Role::Warehouse);
        $this->get(route('labels.print', ['variant' => [$this->rice->id]]))->assertOk()->assertSee('Jasmine rice');

        $response = $this->post(route('labels.pdf'), [
            'template_id' => $this->template('item')->id, 'start' => 5,
            'lines' => [['variant_id' => $this->rice->id, 'copies' => 3]],
        ]);
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('3 labels', ActivityLog::query()->where('event', ActivityEvent::LabelsPrinted)->sole()->description);

        $this->post(route('labels.pdf'), ['template_id' => $this->template('item')->id, 'lines' => [['variant_id' => $this->rice->id, 'copies' => 0]]])
            ->assertSessionHasErrors('lines');
    }

    public function test_bin_labels_print_for_a_location(): void
    {
        $this->as(Role::Administrator);
        $bin = $this->location('WH')->bins()->create(['code' => 'A-01-03']);

        $this->get(route('labels.print', ['location' => $this->location('WH')->id]))->assertOk()->assertSee('A-01-03');
        $this->post(route('labels.pdf'), ['template_id' => $this->template('bin')->id, 'bins' => [$bin->id]])
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_items_of_another_company_cannot_be_printed(): void
    {
        $this->as(Role::Administrator, 'FOOD');
        $this->post(route('labels.pdf'), ['template_id' => $this->template('item')->id, 'lines' => [['variant_id' => $this->rice->id, 'copies' => 1]]])
            ->assertSessionHasErrors('template_id');
        $this->getJson(route('labels.items', ['q' => 'RICE']))->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_price_change_adds_to_reprint_list_and_printing_clears_it(): void
    {
        $this->as(Role::Administrator);
        $variant = $this->variant();

        LabelReprint::record($variant, '12.00', '13.00');
        LabelReprint::record($variant, '13.00', '14.00');
        $reprint = LabelReprint::query()->sole();
        $this->assertSame(['12.00', '14.00'], [$reprint->old_price, $reprint->new_price]);

        $this->get(route('labels.reprints'))->assertOk()->assertSee('$12.00 → $14.00', false);
        $this->get(route('labels.print', ['reprint' => 1]))->assertOk()->assertSee('Jasmine rice');

        $this->post(route('labels.pdf'), [
            'template_id' => $this->template('shelf')->id,
            'lines' => [['variant_id' => $variant->id, 'copies' => 1, 'reprint_id' => $reprint->id]],
        ])->assertOk();
        $this->assertNotNull($reprint->fresh()->printed_at);

        // Changing it back before printing removes the entry.
        LabelReprint::record($variant, '14.00', '15.00');
        LabelReprint::record($variant, '15.00', '14.00');
        $this->assertSame(0, LabelReprint::query()->whereNull('printed_at')->count());
    }

    public function test_editing_a_product_price_records_a_reprint(): void
    {
        $this->as(Role::Administrator);
        $product = $this->rice->product()->with('units')->first();
        $units = $product->units->map(fn ($u) => ['key' => 'u'.$u->id, 'id' => $u->id, 'name' => $u->name, 'factor' => $u->factor])->all();

        $this->put(route('products.update', $product), [
            'name' => $product->name, 'type' => 'stock', 'tax_code_id' => $product->tax_code_id, 'has_variants' => '0', 'track_expiry' => '1',
            'units' => $units, 'variants' => [['id' => $this->rice->id, 'sku' => 'RICE', 'price' => '12.50', 'barcodes' => ['u'.$product->units[0]->id => '9300000000019']]],
        ])->assertSessionHasNoErrors();

        $reprint = LabelReprint::query()->sole();
        $this->assertSame(['12.00', '12.50'], [$reprint->old_price, $reprint->new_price]);
    }

    public function test_templates_are_managed_and_must_fit_the_page(): void
    {
        $this->as(Role::Administrator);
        $this->get(route('labels.templates.index'))->assertOk()->assertSee('Shelf label · A4 21');

        $base = ['name' => 'Big', 'kind' => 'shelf', 'paper' => 'sheet', 'columns' => 3, 'rows' => 8, 'label_width' => 70, 'label_height' => 37, 'margin_top' => 0, 'margin_left' => 0, 'gap_x' => 0, 'gap_y' => 0, 'active' => 1];
        $this->post(route('labels.templates.store'), $base)->assertSessionHasNoErrors();
        $this->post(route('labels.templates.store'), ['label_width' => 80] + $base)->assertSessionHasErrors('label_width');

        $this->post(route('labels.templates.store'), ['name' => 'Roll', 'kind' => 'item', 'paper' => 'roll', 'label_width' => 40, 'label_height' => 30, 'active' => 1])->assertSessionHasNoErrors();
        $roll = LabelTemplate::query()->where('name', 'Roll')->sole();
        $this->assertSame([40.0, 30.0, 1], [$roll->page_width, $roll->page_height, $roll->perPage()]);

        $this->as(Role::Warehouse);
        $this->get(route('labels.templates.index'))->assertForbidden();
    }
}
