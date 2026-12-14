<?php

namespace Tests\Feature\Recruitment;

use App\Models\User;
use App\Modules\Recruitment\Models\JobPosting;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;
use ZipArchive;

abstract class RecruitmentTestCase extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        Storage::fake('local');
    }

    protected function hrd(string $company = 'BGT'): User
    {
        $user = User::factory()->create();
        $this->company($company)->addMember($user, 'custom_hrd', $this->branchOf($company, 'JKT'));

        return $user->refresh();
    }

    /** @param array<string, mixed> $attributes */
    protected function job(array $attributes = [], string $company = 'BGT'): JobPosting
    {
        return $this->inCompany($company, fn () => JobPosting::query()->create($attributes + [
            'title' => 'Staff Operasional Import', 'slug' => JobPosting::makeSlug('Staff Operasional Import'), 'status' => 'open', 'employment_type' => 'tetap',
            'screening_mode' => 'rules', 'cv_required' => true, 'must_have' => ['customs|bea cukai', 'excel'], 'nice_to_have' => ['bahasa inggris'],
            'questions' => [
                ['key' => 'qpengalaman', 'label' => 'Pengalaman minimal (tahun)', 'type' => 'number', 'required' => true, 'options' => [], 'knockout' => ['min' => 2]],
                ['key' => 'qsiap', 'label' => 'Siap ditempatkan di Jakarta?', 'type' => 'yes_no', 'required' => true, 'options' => [], 'knockout' => ['answer' => 'yes']],
            ],
        ]));
    }

    protected function cvPdf(string $text = 'Pengalaman 3 tahun customs clearance dan import. Mahir Excel, bahasa inggris aktif. Email budi@example.com HP 081234567890.', string $name = 'cv-budi.pdf'): UploadedFile
    {
        $pdf = new Dompdf;
        $pdf->loadHtml('<html><body><h1>Curriculum Vitae</h1><p>'.htmlspecialchars($text).'</p></body></html>');
        $pdf->render();
        $path = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($path, $pdf->output());

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    /** PDF sah tanpa teks (seperti CV hasil scan): tidak bisa diekstrak. */
    protected function blankPdf(string $name = 'scan.pdf'): UploadedFile
    {
        $pdf = new Dompdf;
        $pdf->loadHtml('<html><body>&nbsp;</body></html>');
        $pdf->render();
        $path = tempnam(sys_get_temp_dir(), 'bp');
        file_put_contents($path, $pdf->output());

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    protected function cvDocx(string $text, string $name = 'cv.docx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'dx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>'.htmlspecialchars($text).'</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    /** @param array<string, mixed> $override */
    protected function applyPayload(JobPosting $job, array $override = []): array
    {
        return $override + [
            'name' => 'Budi Santoso', 'email' => 'budi@example.com', 'phone' => '081234567890', 'consent' => '1',
            'answers' => ['qpengalaman' => '3', 'qsiap' => 'yes'], 'cv' => $this->cvPdf(),
        ];
    }

    protected function apply(JobPosting $job, array $override = [], string $company = 'BGT')
    {
        return $this->post(route('careers.apply', [$company, $job->slug]), $this->applyPayload($job, $override));
    }
}
