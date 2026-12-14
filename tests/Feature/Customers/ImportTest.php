<?php

namespace Tests\Feature\Customers;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\DuplicateCandidate;
use App\Modules\Customers\Models\ImportBatch;
use App\Modules\Customers\Support\SpreadsheetReader;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Models\Quotation;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const HEADER = ['nama', 'jenis', 'npwp', 'industri', 'kota', 'alamat', 'tier', 'pic_nama', 'pic_jabatan', 'pic_telepon', 'pic_whatsapp', 'pic_email'];

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $this->manager = $this->userWith(['BGT' => Role::Manager, 'BNX' => Role::Manager]);
    }

    /**
     * @param  list<array<int, string>>  $rows
     */
    private function csv(array $rows, string $delimiter = ','): UploadedFile
    {
        $lines = array_map(fn (array $row) => implode($delimiter, array_map(fn ($c) => '"'.str_replace('"', '""', $c).'"', $row)), [self::HEADER, ...$rows]);

        return UploadedFile::fake()->createWithContent('customer.csv', implode("\n", $lines));
    }

    /**
     * @param  list<array<int, string>>  $rows
     */
    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);

        foreach ([self::HEADER, ...$rows] as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return new UploadedFile($path, 'customer.xlsx', null, null, true);
    }

    private function import(UploadedFile $file, array $extra = [])
    {
        return $this->actingAs($this->manager)->post('/customers/import', ['file' => $file, 'branch_id' => $this->branchOf('BGT', 'JKT')->id] + $extra);
    }

    private function batch(): ImportBatch
    {
        return $this->inCompany('BGT', fn () => ImportBatch::query()->latest('id')->firstOrFail());
    }

    public function test_csv_rows_become_customers_contacts_and_leads(): void
    {
        $this->import($this->csv([
            ['PT Alfa Kayu', 'perusahaan', '01.234.567.8-901.234', 'Manufaktur', 'Jepara', 'Jl. Kayu 1', 'a', 'Budi', 'Manager', '0812-1111-2222', '', 'budi@alfa.co.id'],
            ['Hadi Prasetyo', 'perorangan', '', 'Mebel', 'Jepara', '', '', '', '', '', '0857 3333 4444', ''],
        ]))->assertRedirect();

        $batch = $this->batch();
        $this->assertSame([2, 2, 0, 0], [$batch->total, $batch->imported, $batch->duplicates, $batch->rejected]);

        $this->inCompany('BGT', function () {
            $alfa = Customer::query()->with('contacts')->where('name', 'PT Alfa Kayu')->firstOrFail();
            $this->assertSame('012345678901234', $alfa->npwp);
            $this->assertSame('A', $alfa->tier->value);
            $this->assertSame($this->branchOf('BGT', 'JKT')->id, $alfa->branch_id);
            $this->assertSame('6281211112222', $alfa->contacts[0]->phone_e164);

            $hadi = Customer::query()->where('name', 'Hadi Prasetyo')->firstOrFail();
            $this->assertSame('person', $hadi->entity_type->value);

            $leads = Opportunity::query()->unassigned()->with('source')->get();
            $this->assertCount(2, $leads);
            $this->assertSame('Import Excel', $leads[0]->source->name);
        });
    }

    public function test_xlsx_files_are_supported(): void
    {
        $this->import($this->xlsx([['PT Dari Excel', 'perusahaan', '', 'Trading', 'Surabaya', '', 'B', 'Sari', '', '081234567899', '', '']]))->assertRedirect();

        $this->assertSame(1, $this->batch()->imported);
        $this->assertSame(1, $this->inCompany('BGT', fn () => Customer::query()->where('name', 'PT Dari Excel')->count()));
    }

    public function test_semicolon_separated_csv_and_header_aliases_work(): void
    {
        $file = UploadedFile::fake()->createWithContent('indo.csv', "Nama Perusahaan;Kota;Telepon;Email\nPT Titik Koma;Medan;0811 2233 4455;halo@titik.id\n");

        $this->import($file)->assertRedirect();

        $customer = $this->inCompany('BGT', fn () => Customer::query()->with('contacts')->where('name', 'PT Titik Koma')->firstOrFail());
        $this->assertSame('Medan', $customer->city);
        $this->assertSame('6281122334455', $customer->contacts[0]->phone_e164);
    }

    public function test_invalid_rows_are_rejected_with_a_reason_and_good_rows_still_import(): void
    {
        $this->import($this->csv([
            ['', 'perusahaan', '', '', '', '', '', '', '', '', '', ''],
            ['PT NPWP Salah', 'perusahaan', '123', '', '', '', '', '', '', '', '', ''],
            ['PT Tier Salah', 'perusahaan', '', '', '', '', 'Z', '', '', '', '', ''],
            ['PT Email Salah', 'perusahaan', '', '', '', '', '', 'Budi', '', '', '', 'bukan-email'],
            ['PT Telepon Salah', 'perusahaan', '', '', '', '', '', 'Budi', '', 'abc', '', ''],
            ['PT Jenis Salah', 'koperasi', '', '', '', '', '', '', '', '', '', ''],
            ['PT Baik', 'perusahaan', '', '', '', '', '', '', '', '', '', ''],
        ]))->assertRedirect();

        $batch = $this->batch();
        $this->assertSame([7, 1, 0, 6], [$batch->total, $batch->imported, $batch->duplicates, $batch->rejected]);
        $this->assertSame([2, 3, 4, 5, 6, 7], array_column($batch->rejections, 'row'));
        $this->assertStringContainsString('Nama wajib diisi', $batch->rejections[0]['message']);
        $this->assertSame(['PT Baik'], $this->inCompany('BGT', fn () => Customer::query()->pluck('name')->all()));
    }

    public function test_rows_similar_to_existing_customers_become_candidates_instead_of_duplicates(): void
    {
        $existing = $this->inCompany('BGT', function () {
            $customer = Customer::factory()->create(['name' => 'PT Samudra Niaga Lestari']);
            Contact::factory()->create(['customer_id' => $customer->id, 'phone_e164' => '081234567890']);

            return $customer;
        });

        $this->import($this->csv([
            ['Samudra Niaga Lestari, PT', 'perusahaan', '', '', '', '', '', 'Budi', '', '0812-3456-7890', '', ''],
            ['PT Benar Baru', 'perusahaan', '', '', '', '', '', '', '', '', '', ''],
        ]))->assertRedirect();

        $batch = $this->batch();
        $this->assertSame([1, 1], [$batch->imported, $batch->duplicates]);
        $this->assertSame(1, $this->inCompany('BGT', fn () => Customer::query()->where('name', 'like', '%Samudra%')->count()));

        $candidate = $this->inCompany('BGT', fn () => DuplicateCandidate::query()->firstOrFail());
        $this->assertSame($existing->id, $candidate->customer_id);
        $this->assertStringContainsString('Nama sama', $candidate->matched_on);
        $this->assertStringContainsString('Nomor telepon sama', $candidate->matched_on);
    }

    public function test_customer_list_shows_the_pending_duplicate_panel_only_to_those_who_can_decide(): void
    {
        $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Samudra Niaga Lestari']));
        $this->import($this->csv([['Samudra Niaga Lestari, PT', 'perusahaan', '', '', '', '', '', '', '', '', '', '']]))->assertRedirect();

        $this->actingAs($this->manager)->get(route('customers.index'))->assertOk()
            ->assertSee('1 kemungkinan duplikat menunggu keputusan')->assertSee('PT Samudra Niaga Lestari')->assertSee('Tinjau');

        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $this->actingAs($sales)->get(route('customers.index'))->assertOk()->assertDontSee('kemungkinan duplikat');

        $candidate = $this->inCompany('BGT', fn () => DuplicateCandidate::query()->firstOrFail());
        $this->actingAs($this->manager)->post(route('customers.duplicates.resolve', $candidate), ['decision' => 'skip']);
        $this->get(route('customers.index'))->assertDontSee('kemungkinan duplikat');
    }

    public function test_duplicates_inside_the_same_file_are_caught(): void
    {
        $this->import($this->csv([
            ['PT Kembar Jaya', 'perusahaan', '', '', '', '', '', '', '', '', '', ''],
            ['Kembar Jaya', 'perusahaan', '', '', '', '', '', '', '', '', '', ''],
        ]))->assertRedirect();

        $batch = $this->batch();
        $this->assertSame([1, 1], [$batch->imported, $batch->duplicates]);
    }

    public function test_merge_fills_blanks_and_adds_a_new_contact_without_creating_a_customer(): void
    {
        $existing = $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Gabung', 'city' => null, 'industry' => 'Trading']));
        $this->import($this->csv([['PT Gabung', 'perusahaan', '', 'Manufaktur', 'Bekasi', '', '', 'Rina', 'Finance', '0877-1111-2222', '', '']]));
        $candidate = $this->inCompany('BGT', fn () => DuplicateCandidate::query()->firstOrFail());

        $this->post("/duplicates/{$candidate->id}/resolve", ['decision' => 'merge'])->assertRedirect();

        $this->inCompany('BGT', function () use ($existing, $candidate) {
            $fresh = Customer::query()->with('contacts')->findOrFail($existing->id);
            $this->assertSame('Bekasi', $fresh->city, 'Kolom kosong diisi.');
            $this->assertSame('Trading', $fresh->industry, 'Kolom terisi tidak ditimpa.');
            $this->assertSame(['Rina'], $fresh->contacts->pluck('name')->all());
            $this->assertSame(1, Customer::query()->count());
            $this->assertSame('merge', $candidate->fresh()->decision);
        });
    }

    public function test_keep_both_creates_the_customer_and_skip_does_nothing(): void
    {
        $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Kembaran']));
        $this->import($this->csv([['PT Kembaran', 'perusahaan', '', '', '', '', '', '', '', '', '', ''], ['Kembaran PT', 'perusahaan', '', '', '', '', '', '', '', '', '', '']]));
        [$first, $second] = $this->inCompany('BGT', fn () => DuplicateCandidate::query()->orderBy('id')->get()->all());

        $this->post("/duplicates/{$first->id}/resolve", ['decision' => 'keep_both']);
        $this->post("/duplicates/{$second->id}/resolve", ['decision' => 'skip']);

        $this->assertSame(2, $this->inCompany('BGT', fn () => Customer::query()->count()));
        $this->assertSame(1, $this->inCompany('BGT', fn () => Opportunity::query()->count()), 'Hanya keep_both membuat lead.');
    }

    public function test_a_decision_is_final_and_cannot_be_applied_twice(): void
    {
        $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Sekali']));
        $this->import($this->csv([['PT Sekali', 'perusahaan', '', '', '', '', '', '', '', '', '', '']]));
        $candidate = $this->inCompany('BGT', fn () => DuplicateCandidate::query()->firstOrFail());

        $this->post("/duplicates/{$candidate->id}/resolve", ['decision' => 'keep_both']);
        $this->post("/duplicates/{$candidate->id}/resolve", ['decision' => 'keep_both']);

        $this->assertSame(2, $this->inCompany('BGT', fn () => Customer::query()->count()));
        $this->post("/duplicates/{$candidate->id}/resolve", ['decision' => 'hapus-semua'])->assertSessionHasErrors('decision');
    }

    public function test_leads_can_be_switched_off(): void
    {
        $this->import($this->csv([['PT Tanpa Lead', 'perusahaan', '', '', '', '', '', '', '', '', '', '']]), ['create_leads' => '0'])->assertRedirect();

        $this->assertSame(1, $this->inCompany('BGT', fn () => Customer::query()->count()));
        $this->assertSame(0, $this->inCompany('BGT', fn () => Opportunity::query()->count()));
    }

    public function test_bad_files_are_rejected_with_a_clear_message(): void
    {
        $this->actingAs($this->manager);

        $this->post('/customers/import', [])->assertSessionHasErrors('file');
        $this->post('/customers/import', ['file' => UploadedFile::fake()->create('foto.png', 10, 'image/png')])->assertSessionHasErrors('file');
        $this->post('/customers/import', ['file' => UploadedFile::fake()->createWithContent('x.csv', "kolom_lain\nabc\n")])->assertSessionHasErrors(['file' => 'Kolom "nama" tidak ditemukan. Gunakan template yang disediakan.']);
        $this->post('/customers/import', ['file' => UploadedFile::fake()->createWithContent('kosong.csv', '')])->assertSessionHasErrors('file');
        $this->post('/customers/import', ['file' => UploadedFile::fake()->createWithContent('header-saja.csv', implode(',', self::HEADER)."\n")])->assertSessionHasErrors('file');
        $this->post('/customers/import', ['file' => UploadedFile::fake()->createWithContent('rusak.xlsx', 'bukan zip')])->assertSessionHasErrors('file');
        $this->post('/customers/import', ['file' => UploadedFile::fake()->create('besar.csv', 6000)])->assertSessionHasErrors('file');

        $this->assertSame(0, $this->inCompany('BGT', fn () => ImportBatch::query()->count()));
    }

    public function test_the_row_limit_is_enforced(): void
    {
        $rows = array_fill(0, SpreadsheetReader::MAX_ROWS + 1, ['PT Banyak', 'perusahaan', '', '', '', '', '', '', '', '', '', '']);

        $this->import($this->csv($rows))->assertSessionHasErrors('file');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Customer::query()->count()));
    }

    public function test_formula_like_cells_are_stored_as_text(): void
    {
        $this->import($this->csv([['=HYPERLINK("http://x")', 'perusahaan', '', '', '', '', '', '', '', '', '', '']]))->assertRedirect();

        $this->assertSame('=HYPERLINK("http://x")', $this->inCompany('BGT', fn () => Customer::query()->firstOrFail()->name));
    }

    public function test_only_users_with_the_right_permissions_can_import_and_resolve(): void
    {
        $supervisor = $this->userWith(['BGT' => Role::Supervisor]);
        $sales = $this->userWith(['BGT' => Role::Sales]);

        $this->actingAs($supervisor)->get('/customers/import')->assertForbidden();
        $this->actingAs($sales)->get('/customers/import')->assertForbidden();
        $this->post('/customers/import', ['file' => $this->csv([])])->assertForbidden();

        $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Putusan']));
        $this->import($this->csv([['PT Putusan', 'perusahaan', '', '', '', '', '', '', '', '', '', '']]));
        $batch = $this->batch();
        $candidate = $this->inCompany('BGT', fn () => DuplicateCandidate::query()->firstOrFail());

        $this->actingAs($supervisor)->get("/imports/{$batch->id}")->assertOk()->assertSee('Menunggu keputusan Manager atau Admin');
        $this->post("/duplicates/{$candidate->id}/resolve", ['decision' => 'merge'])->assertForbidden();
        $this->actingAs($sales)->get("/imports/{$batch->id}")->assertForbidden();
    }

    public function test_imports_and_candidates_of_another_company_are_not_reachable(): void
    {
        $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Rahasia']));
        $this->import($this->csv([['PT Rahasia', 'perusahaan', '', '', '', '', '', '', '', '', '', '']]));
        $batch = $this->batch();
        $candidate = $this->inCompany('BGT', fn () => DuplicateCandidate::query()->firstOrFail());

        $this->post('/company', ['company_id' => $this->company('BNX')->id]);

        $this->get("/imports/{$batch->id}")->assertNotFound();
        $this->post("/duplicates/{$candidate->id}/resolve", ['decision' => 'merge'])->assertNotFound();
    }

    public function test_result_page_and_template_download_work(): void
    {
        $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Ada']));
        $this->import($this->csv([['PT Ada', 'perusahaan', '', '', '', '', '', '', '', '', '', ''], ['', 'perusahaan', '', '', '', '', '', '', '', '', '', '']]));
        $batch = $this->batch();

        $this->get("/imports/{$batch->id}")->assertOk()->assertSee('Kemungkinan duplikat')->assertSee('Baris ditolak')->assertSee('Gabungkan');
        $this->get('/customers/import')->assertOk()->assertSee('Unduh template (.xlsx)');

        $download = $this->get('/customers/import/template');
        $download->assertOk()->assertDownload('template-import-customer.xlsx');

        // Template bisa langsung diunggah kembali: baris pertama adalah header, bukan kop.
        $copy = tempnam(sys_get_temp_dir(), 'tp').'.xlsx';
        copy($download->baseResponse->getFile()->getPathname(), $copy);
        $rows = app(SpreadsheetReader::class)->read(new UploadedFile($copy, 'template.xlsx', null, null, true));
        $this->assertSame('PT Contoh Niaga Sejahtera', $rows[0]['nama']);
        $this->assertArrayHasKey('pic_whatsapp', $rows[0]);
    }

    public function test_the_contact_consent_source_is_recorded(): void
    {
        $this->import($this->csv([['PT Persetujuan', 'perusahaan', '', '', '', '', '', 'Budi', '', '0812999888', '', '']]));

        $this->assertSame('import', $this->inCompany('BGT', fn () => Contact::query()->firstOrFail()->consent_source));
    }

    public function test_customer_page_shows_retention_status_and_creates_a_follow_up_task(): void
    {
        $dormant = $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Lama Diam', 'status' => 'active', 'last_order_on' => now()->subDays(200), 'owner_id' => $this->manager->id]));
        $fine = $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Aktif', 'status' => 'active', 'last_order_on' => now()->subDays(5)]));

        $this->actingAs($this->manager)->get(route('customers.show', $dormant))->assertOk()->assertSee('Retensi')->assertSee('Lama tidak order')->assertSee('Buat task follow-up');
        $this->get(route('customers.show', $fine))->assertOk()->assertSee('Terjaga')->assertDontSee('Buat task follow-up');

        $this->post(route('retention.task', $dormant))->assertSessionHas('status');
        $this->get(route('customers.show', $dormant))->assertSee('Task retensi sudah terbuka')->assertDontSee('Buat task follow-up');
    }

    public function test_customer_page_summarises_the_active_opportunity_and_latest_quotation(): void
    {
        $customer = $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Ringkas']));
        $this->inCompany('BGT', function () use ($customer): void {
            Opportunity::factory()->create(['customer_id' => $customer->id, 'title' => 'FCL Jakarta-Surabaya', 'stage' => 'negotiation']);
            Quotation::factory()->create(['customer_id' => $customer->id, 'number' => 'QT/BGT/TES/0001', 'status' => 'sent', 'owner_id' => $this->manager->id]);
        });

        $this->actingAs($this->manager)->get(route('customers.show', $customer))->assertOk()
            ->assertSee('Opportunity aktif')->assertSee('FCL Jakarta-Surabaya')->assertSee('Quotation terakhir')->assertSee('QT/BGT/TES/0001');
    }
}
