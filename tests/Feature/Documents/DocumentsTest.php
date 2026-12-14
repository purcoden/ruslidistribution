<?php

namespace Tests\Feature\Documents;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Notifications\Support\Notifier;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class DocumentsTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        Storage::fake('local');
    }

    private function sales(string $company = 'BGT', string $branch = 'JKT'): User
    {
        return $this->userWith([$company => [Role::Sales, $branch]]);
    }

    private function customerFor(User $owner, array $attrs = [], string $company = 'BGT'): Customer
    {
        return $this->inCompany($company, fn () => Customer::factory()->create($attrs + ['owner_id' => $owner->id, 'branch_id' => $this->branchOf($company, 'JKT')->id]));
    }

    private function file(string $name, string $content, ?string $mime = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    private function pdf(string $name = 'npwp.pdf'): UploadedFile
    {
        return $this->file($name, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF", 'application/pdf');
    }

    private function png(string $name = 'ktp.png'): UploadedFile
    {
        ob_start();
        imagepng(imagecreatetruecolor(40, 40));

        return $this->file($name, (string) ob_get_clean(), 'image/png');
    }

    private function docx(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'dx');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<w:document/>');
        $zip->close();

        return new UploadedFile($path, 'kontrak.docx', null, null, true);
    }

    private function upload(User $user, Customer $customer, UploadedFile $file, array $extra = [])
    {
        return $this->actingAs($user)->post(route('documents.store', $customer), $extra + ['file' => $file, 'category' => 'npwp']);
    }

    // ---- Unggah ----

    public function test_upload_stores_a_private_randomly_named_file_with_metadata(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $this->upload($sales, $customer, $this->pdf(), ['title' => 'NPWP PT Satu', 'expires_on' => now()->addYear()->format('Y-m-d')])->assertSessionHas('status', 'Dokumen diunggah.');

        $doc = $this->inCompany('BGT', fn () => Document::query()->sole());
        $this->assertSame('NPWP PT Satu', $doc->title);
        $this->assertSame('npwp.pdf', $doc->original_name);
        $this->assertSame('application/pdf', $doc->mime);
        $this->assertSame($sales->id, $doc->uploaded_by);
        $this->assertSame(64, strlen($doc->sha256));
        $this->assertMatchesRegularExpression('#^documents/'.$doc->company_id.'/'.$customer->id.'/[0-9a-f-]{36}\.pdf$#', $doc->path);
        Storage::disk('local')->assertExists($doc->path);
        $this->assertStringNotContainsString('npwp', $doc->path);
    }

    public function test_all_allowed_types_are_accepted(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $this->upload($sales, $customer, $this->png())->assertSessionHasNoErrors();
        $this->upload($sales, $customer, $this->docx(), ['category' => 'contract'])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(['image/png', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'], $this->inCompany('BGT', fn () => Document::query()->pluck('mime')->all()));
    }

    public function test_dangerous_mismatched_oversized_and_invalid_uploads_are_rejected_and_leave_no_files(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $this->upload($sales, $customer, $this->file('shell.php', '<?php system($_GET[0]);'))->assertSessionHasErrors('file');
        $this->upload($sales, $customer, $this->file('trojan.pdf', "MZ\x90\x00 bukan pdf sungguhan"))->assertSessionHasErrors('file');
        $this->upload($sales, $customer, $this->file('palsu.png', '%PDF-1.4 pdf menyamar png'))->assertSessionHasErrors('file');
        $this->upload($sales, $customer, $this->file('skrip.pdf', '<script>alert(1)</script>'))->assertSessionHasErrors('file');
        $this->upload($sales, $customer, $this->file('x.html', '<html></html>'))->assertSessionHasErrors('file');
        $this->upload($sales, $customer, $this->file('besar.pdf', '%PDF-1.4'.str_repeat('a', 11 * 1024 * 1024)))->assertSessionHasErrors('file');
        $this->upload($sales, $customer, $this->pdf(), ['category' => 'rahasia'])->assertSessionHasErrors('category');
        $this->upload($sales, $customer, $this->pdf(), ['category' => ''])->assertSessionHasErrors('category');
        $this->upload($sales, $customer, $this->pdf(), ['expires_on' => 'besok'])->assertSessionHasErrors('expires_on');
        $this->actingAs($sales)->post(route('documents.store', $customer), ['category' => 'npwp'])->assertSessionHasErrors('file');

        $this->assertSame(0, $this->inCompany('BGT', fn () => Document::query()->count()));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_client_supplied_names_are_sanitised(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $this->upload($sales, $customer, $this->pdf('../../etc/pass"wd<>.pdf'))->assertSessionHasNoErrors();

        $doc = $this->inCompany('BGT', fn () => Document::query()->sole());
        $this->assertStringNotContainsString('/', $doc->original_name);
        $this->assertStringNotContainsString('"', $doc->original_name);
        $this->assertStringNotContainsString('..', $doc->path);
        $this->assertStringStartsWith('documents/', $doc->path);
    }

    public function test_only_people_who_may_see_the_customer_and_have_the_permission_can_upload(): void
    {
        $owner = $this->sales();
        $colleague = $this->sales();
        $customer = $this->customerFor($owner);

        $this->upload($colleague, $customer, $this->pdf())->assertForbidden();
        $this->upload($this->userWith(['BGT' => Role::Direksi]), $customer, $this->pdf())->assertForbidden();
        $bnx = $this->sales('BNX');
        $this->upload($bnx, $customer, $this->pdf())->assertNotFound();
        $this->upload($this->userWith(['BGT' => [Role::Supervisor, 'JKT']]), $customer, $this->pdf())->assertSessionHasNoErrors();
        $this->assertSame(1, $this->inCompany('BGT', fn () => Document::query()->count()));
    }

    // ---- Unduh ----

    private function seeded(): array
    {
        $owner = $this->sales();
        $customer = $this->customerFor($owner);
        $this->upload($owner, $customer, $this->pdf('kontrak"asli.pdf'));

        return [$owner, $customer, $this->inCompany('BGT', fn () => Document::query()->sole())];
    }

    public function test_download_is_authorised_and_hardened(): void
    {
        [$owner, , $doc] = $this->seeded();

        $res = $this->actingAs($owner)->get(route('documents.download', $doc))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString('sandbox', $res->headers->get('Content-Security-Policy'));

        $inline = $this->get(route('documents.download', [$doc, 'inline' => 1]));
        $this->assertStringContainsString('inline', $inline->headers->get('Content-Disposition'));

        $this->actingAs($this->sales())->get(route('documents.download', $doc))->assertForbidden();
        $this->actingAs($this->sales('BNX'))->get(route('documents.download', $doc))->assertNotFound();
        $this->actingAs($this->userWith(['BGT' => [Role::Supervisor, 'SBY']]))->get(route('documents.download', $doc))->assertOk();   // supervisor melihat seluruh perusahaan
    }

    public function test_office_files_are_never_served_inline(): void
    {
        $owner = $this->sales();
        $customer = $this->customerFor($owner);
        $this->upload($owner, $customer, $this->docx(), ['category' => 'contract']);
        $doc = $this->inCompany('BGT', fn () => Document::query()->sole());

        $res = $this->get(route('documents.download', [$doc, 'inline' => 1]));
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));
    }

    public function test_missing_file_on_disk_is_a_404(): void
    {
        [$owner, , $doc] = $this->seeded();
        Storage::disk('local')->delete($doc->path);

        $this->actingAs($owner)->get(route('documents.download', $doc))->assertNotFound();
    }

    // ---- Hapus, tampilan, audit ----

    public function test_delete_needs_the_delete_permission_and_customer_access(): void
    {
        [$owner, , $doc] = $this->seeded();

        $this->actingAs($owner)->delete(route('documents.destroy', $doc))->assertForbidden();   // sales tidak punya documents.delete
        $this->actingAs($this->userWith(['BGT' => [Role::Manager, 'SBY']]))->delete(route('documents.destroy', $doc))->assertForbidden();   // cabang lain
        $this->actingAs($this->userWith(['BGT' => [Role::Manager, 'JKT']]))->delete(route('documents.destroy', $doc))->assertSessionHas('status', 'Dokumen dihapus.');

        $this->assertSame(0, $this->inCompany('BGT', fn () => Document::query()->count()));
        $this->actingAs($owner)->get(route('documents.download', $doc))->assertNotFound();
    }

    public function test_customer_page_shows_the_documents_section_per_permission(): void
    {
        [$owner, $customer] = $this->seeded();

        $this->actingAs($owner)->get(route('customers.show', $customer))->assertOk()->assertSee('id="dokumen"', false)->assertSee('kontrak_asli.pdf')->assertSee('Unggah')->assertDontSee('Hapus dokumen');
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->get(route('customers.show', $customer))->assertSee('kontrak_asli.pdf')->assertDontSee('>Unggah<', false);
        $this->actingAs($this->userWith(['BGT' => [Role::Manager, 'JKT']]))->get(route('customers.show', $customer))->assertSee('Hapus');
    }

    public function test_index_scopes_filters_and_shows_expiry(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $ca = $this->customerFor($a, ['name' => 'PT Punya A']);
        $cb = $this->customerFor($b, ['name' => 'PT Punya B']);
        $this->upload($a, $ca, $this->pdf(), ['title' => 'Doc A Segera', 'expires_on' => now()->addDays(10)->format('Y-m-d')]);
        $this->upload($a, $ca, $this->pdf(), ['title' => 'Doc A Lewat', 'expires_on' => now()->subDays(3)->format('Y-m-d'), 'category' => 'contract']);
        $this->upload($a, $ca, $this->pdf(), ['title' => 'Doc A Jauh', 'expires_on' => now()->addYear()->format('Y-m-d')]);
        $this->upload($b, $cb, $this->pdf(), ['title' => 'Doc B']);
        $other = $this->sales('BNX');
        $this->upload($other, $this->customerFor($other, ['name' => 'PT BNX'], 'BNX'), $this->pdf(), ['title' => 'Doc BNX']);

        $this->actingAs($a)->get(route('documents.index'))->assertOk()->assertSee('Doc A Segera')->assertDontSee('Doc B')->assertDontSee('Doc BNX');
        $this->get(route('documents.index', ['expiry' => 'soon']))->assertSee('Doc A Segera')->assertDontSee('Doc A Lewat')->assertDontSee('Doc A Jauh');
        $this->get(route('documents.index', ['expiry' => 'expired']))->assertSee('Doc A Lewat')->assertSee('Kedaluwarsa')->assertDontSee('Doc A Segera');
        $this->get(route('documents.index', ['category' => 'contract']))->assertSee('Doc A Lewat')->assertDontSee('Doc A Segera');
        $this->get(route('documents.index', ['q' => 'Punya A']))->assertSee('Doc A Segera');
        $this->get(route('documents.index', ['category' => 'ngawur']))->assertSessionHasErrors('category');
        $this->actingAs($this->userWith(['BGT' => [Role::Supervisor, 'JKT']]))->get(route('documents.index'))->assertSee('Doc A Segera')->assertSee('Doc B')->assertDontSee('Doc BNX');
    }

    public function test_audit_log_records_uploads_without_path_or_hash(): void
    {
        [, , $doc] = $this->seeded();

        $log = AuditLog::query()->withoutGlobalScopes()->where('auditable_type', Document::class)->where('action', 'created')->sole();
        $this->assertArrayHasKey('title', $log->new_values);
        $this->assertArrayNotHasKey('path', $log->new_values);
        $this->assertArrayNotHasKey('sha256', $log->new_values);
        $this->assertNotNull($doc);
    }

    // ---- Kedaluwarsa ----

    public function test_expiring_command_notifies_the_owner_once_and_isolates_companies(): void
    {
        $owner = $this->sales();
        $customer = $this->customerFor($owner, ['name' => 'PT Segera']);
        $this->upload($owner, $customer, $this->pdf(), ['title' => 'NPWP', 'expires_on' => now()->addDays(10)->format('Y-m-d')]);
        $this->upload($owner, $customer, $this->pdf(), ['title' => 'Masih lama', 'expires_on' => now()->addDays(200)->format('Y-m-d')]);
        $this->upload($owner, $customer, $this->pdf(), ['title' => 'Tanpa batas']);
        $bnx = $this->sales('BNX');
        $this->upload($bnx, $this->customerFor($bnx, [], 'BNX'), $this->pdf(), ['title' => 'BNX segera', 'expires_on' => now()->addDays(5)->format('Y-m-d')]);

        $this->artisan('documents:expiring')->expectsOutputToContain('2 notifikasi dokumen dikirim.')->assertSuccessful();
        $this->artisan('documents:expiring')->expectsOutputToContain('0 notifikasi dokumen dikirim.')->assertSuccessful();

        $n = DatabaseNotification::query()->where('notifiable_id', $owner->id)->sole();
        $this->assertSame('/customers/'.$customer->id.'#dokumen', $n->data['url']);
        $this->assertStringContainsString('PT Segera', $n->data['body']);
        $this->assertSame($this->company('BGT')->id, $n->data['company_id']);
        $this->assertSame($this->company('BNX')->id, DatabaseNotification::query()->where('notifiable_id', $bnx->id)->sole()->data['company_id']);
        $this->assertSame(DocumentStore::MAX_KB, 10240);
        $this->assertTrue(class_exists(Notifier::class));
    }

    public function test_guests_cannot_reach_documents(): void
    {
        $this->get(route('documents.index'))->assertRedirect(route('login'));
        $this->get('/documents/1/download')->assertRedirect(route('login'));
    }
}
