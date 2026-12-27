<?php

namespace Tests\Feature\Imports;

use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAddress;
use App\Modules\Purchasing\Models\Supplier;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        Storage::fake('local');
    }

    private function admin(string $company = 'SHOP'): void
    {
        $this->actingAs($this->userWith([$company => Role::Administrator]))->post(route('company.switch'), ['company_id' => $this->company($company)->id]);
    }

    /**
     * @param  list<list<string>>  $rows  first row = headers
     */
    private function csv(array $rows): UploadedFile
    {
        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);

        return UploadedFile::fake()->createWithContent('data.csv', stream_get_contents($handle));
    }

    private function upload(string $type, UploadedFile $file): string
    {
        $response = $this->post(route('imports.upload', $type), ['file' => $file])->assertSessionHasNoErrors();
        preg_match('/[0-9a-f-]{36}$/', $response->headers->get('Location'), $m);

        return $m[0];
    }

    public function test_products_are_checked_then_imported_with_variants_units_and_new_categories(): void
    {
        $this->admin();
        $token = $this->upload('products', $this->csv([
            ['Product name', 'SKU', 'Variant options', 'Category', 'Brand', 'Tax code', 'Price', 'Purchase price', 'Net content', 'Base unit', 'Barcode', 'Unit 2', 'Unit 2 contains', 'Supplier'],
            ['Jasmine rice', 'RICE-5', '', 'Pantry > Rice', 'Golden', 'FRE', '12', '8.5', '5 kg', 'Bag', '9300000000019', 'Carton', '4', 'Sunrise Wholesale'],
            ['Oak chair', 'CH-N', 'Colour: Natural', '', '', '', '149', '', '', '', '', '', '', ''],
            ['Oak chair', 'CH-B', 'Colour: Black', '', '', '', '159', '', '', '', '', '', '', ''],
        ]));

        $this->get(route('imports.preview', ['products', $token]))->assertOk()->assertSee('2 products in the file')->assertSee('Import');
        $this->assertSame(0, Product::query()->count(), 'Nothing is saved before the import is confirmed.');

        $this->post(route('imports.run', ['products', $token]))->assertRedirect(route('products.index'));

        $rice = ProductVariant::query()->where('sku', 'RICE-5')->with(['product.units', 'product.category.parent', 'product.brand', 'product.supplier', 'product.taxCode', 'barcodes'])->sole();
        $this->assertSame('12.00', $rice->price);
        $this->assertSame('8.5000', $rice->initial_cost);
        $this->assertSame(['5.000', 'kg'], [$rice->content_quantity, $rice->content_unit]);
        $this->assertSame(['Bag' => 1, 'Carton' => 4], $rice->product->units->pluck('factor', 'name')->all());
        $this->assertSame('Pantry › Rice', $rice->product->category->fullName());
        $this->assertSame(['Golden', 'FRE'], [$rice->product->brand->name, $rice->product->taxCode->code]);
        $this->assertSame('Sunrise Wholesale', $rice->product->supplier->name);
        $this->assertSame('9300000000019', $rice->barcodes->firstWhere('unit_id', $rice->product->units->firstWhere('name', 'Bag')->id)->code);

        $chair = Product::query()->where('name', 'Oak chair')->with('variants.barcodes')->sole();
        $this->assertTrue($chair->has_variants);
        $this->assertSame(['Natural', 'Black'], $chair->variants->sortBy('sort')->map(fn ($v) => $v->options['Colour'])->values()->all());
        $this->assertTrue($chair->variants->every(fn ($v) => $v->barcodes->sole()->internal), 'Stock items without a barcode get an internal one.');

        $this->assertStringContainsString('Imported 2 products', ActivityLog::query()->where('event', ActivityEvent::DataImported)->sole()->description);
        $this->assertSame(0, ActivityLog::query()->where('event', ActivityEvent::ProductCreated)->count(), 'One log entry for the import, not one per product.');
        $this->assertSame([], Storage::disk('local')->allFiles(), 'The uploaded file is removed after the import.');
    }

    public function test_any_problem_blocks_the_whole_file_and_is_shown_per_row(): void
    {
        $this->admin();
        ProductCategory::query()->forceCreate(['company_id' => $this->company('SHOP')->id, 'name' => 'Existing']);
        $this->post(route('imports.upload', 'products'), ['file' => $this->csv([
            ['Product name', 'SKU', 'Price', 'Tax code', 'Barcode', 'Variant options'],
            ['Good item', 'A-1', '5', '', '9300000000019', ''],
            ['Bad price', 'A-2', 'abc', 'XYZ', '9300000000019', ''],
            ['Chair', 'C-1', '10', '', '', 'Colour: Red'],
            ['Chair', 'C-2', '10', '', '', ''],
        ])]);
        $token = array_key_first(session('imports'));

        $this->get(route('imports.preview', ['products', $token]))->assertOk()
            ->assertSee('2 rows have problems')
            ->assertSee('Row 3')->assertSee('The Price field must be a number.')->assertSee('Tax code “XYZ”', false)
            ->assertSee('Barcode 9300000000019 is in the file twice (row 2).')
            ->assertSee('Row 5')->assertSee('each needs Variant options')
            ->assertDontSee('data-confirm-ok="Import"', false);

        $this->post(route('imports.run', ['products', $token]))->assertRedirect(route('imports.preview', ['products', $token]));
        $this->assertSame(0, Product::query()->count());
    }

    public function test_existing_skus_and_product_names_are_refused(): void
    {
        $this->admin();
        $this->post(route('products.store'), [
            'name' => 'Jasmine rice', 'type' => 'stock', 'supplier_name' => 'Sunrise Wholesale', 'tax_code_id' => $this->company('SHOP')->taxCodes()->value('id'), 'has_variants' => '0',
            'units' => [['key' => 'u1', 'name' => 'Pcs', 'factor' => '1']], 'variants' => [['sku' => 'RICE-5', 'price' => '10', 'barcodes' => []]],
        ])->assertSessionHasNoErrors();

        $token = $this->upload('products', $this->csv([['Product name', 'SKU', 'Price'], ['Jasmine rice', 'RICE-6', '1'], ['Other', 'rice-5', '1']]));
        $this->get(route('imports.preview', ['products', $token]))
            ->assertSee('A product called “Jasmine rice” already exists.', false)->assertSee('SKU rice-5 already exists.');
    }

    public function test_suppliers_import_with_automatic_codes(): void
    {
        $this->admin();
        $token = $this->upload('suppliers', $this->csv([
            ['Code', 'Name', 'Country', 'Currency', 'Email', 'State', 'Postcode'],
            ['', 'Golden Grain', 'AU', '', 'Orders@Golden.test', 'nsw', '2128'],
            ['', 'Shanghai Foods', 'China', 'CNY', '', '', ''],
        ]));
        $this->get(route('imports.preview', ['suppliers', $token]))->assertOk()->assertSee('2 suppliers in the file');
        $this->post(route('imports.run', ['suppliers', $token]))->assertRedirect(route('suppliers.index'));

        $suppliers = Supplier::query()->orderBy('code')->get();
        $this->assertSame(['S0001', 'S0002'], $suppliers->pluck('code')->all());
        $this->assertSame(['AU', 'CN'], $suppliers->pluck('country')->all());
        $this->assertSame(['AUD', 'CNY'], $suppliers->pluck('currency')->all());
        $this->assertSame('orders@golden.test', $suppliers[0]->email);
        $this->assertSame(30, $suppliers[0]->payment_terms_days);
    }

    public function test_customers_import_links_an_existing_customer_by_email(): void
    {
        $existing = Customer::query()->create(['type' => 'individual', 'name' => 'Sam Lee', 'email' => 'sam@example.com']);
        $existing->profiles()->create(['company_id' => $this->company('FOOD')->id, 'code' => 'C00001']);

        $this->admin();
        $token = $this->upload('customers', $this->csv([
            ['Name', 'Email', 'ABN', 'Address', 'Suburb', 'State', 'Postcode'],
            ['Sam Lee', 'SAM@example.com', '', '', '', '', ''],
            ['Corner Mart', 'shop@corner.test', '', '5 Market Rd', 'Flemington', 'NSW', '2140'],
        ]));
        $this->get(route('imports.preview', ['customers', $token]))->assertSee('Already a customer in another company');
        $this->post(route('imports.run', ['customers', $token]))->assertRedirect(route('customers.index'));

        $this->assertSame(2, Customer::query()->count());
        $this->assertSame(2, $existing->profiles()->count());
        $corner = Customer::query()->where('email', 'shop@corner.test')->sole();
        $this->assertSame('Flemington', CustomerAddress::query()->where('customer_id', $corner->id)->where('company_id', $this->company('SHOP')->id)->sole()->suburb);

        // Importing the same file again is refused.
        $token = $this->upload('customers', $this->csv([['Name', 'Email'], ['Sam Lee', 'sam@example.com']]));
        $this->get(route('imports.preview', ['customers', $token]))->assertSee('is already a customer of');
    }

    public function test_template_download_and_permissions(): void
    {
        $this->admin();
        $response = $this->get(route('imports.template', ['products', 'xlsx']))->assertOk();
        $reader = new Reader;
        $reader->open($response->getFile()->getPathname());
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets[] = $sheet->getName();
            if ($sheet->getName() === 'Products') {
                foreach ($sheet->getRowIterator() as $row) {
                    /** @var Row $row */
                    $this->assertSame('Product name', $row->toArray()[0]);
                    break;
                }
            }
        }
        $reader->close();
        $this->assertSame(['Products', 'Example', 'Instructions'], $sheets);
        $this->get(route('imports.template', ['suppliers', 'csv']))->assertOk();

        $this->actingAs($this->userWith(['SHOP' => Role::Purchasing]));
        $this->get(route('imports.show', 'suppliers'))->assertForbidden();
    }

    public function test_a_file_without_the_template_headers_is_refused(): void
    {
        $this->admin();
        $token = $this->upload('suppliers', $this->csv([['foo', 'bar'], ['1', '2']]));
        $this->get(route('imports.preview', ['suppliers', $token]))->assertRedirect(route('imports.show', 'suppliers'))
            ->assertSessionHasErrors(['file' => 'The first row must hold the column names from the template.']);
    }
}
