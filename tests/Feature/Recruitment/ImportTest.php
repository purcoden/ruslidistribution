<?php

namespace Tests\Feature\Recruitment;

use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Support\Enums\Role;
use Illuminate\Http\UploadedFile;

class ImportTest extends RecruitmentTestCase
{
    private function csv(string $content, string $name = 'pelamar.csv'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cs');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'text/csv', null, true);
    }

    public function test_cv_import_reads_contacts_from_the_cv_and_skips_duplicates(): void
    {
        $job = $this->job();
        $this->actingAs($this->hrd());

        $this->post(route('recruitment.import.store'), [
            'job_id' => $job->id, 'source' => 'jobstreet',
            'cvs' => [
                $this->cvPdf('Siti Rahma. Ahli customs dan Excel. Email siti.rahma@example.com HP 0813-5555-1234. Pengalaman 4 tahun.', 'CV_Siti_Rahma_final.pdf'),
                $this->cvPdf('Siti Rahma versi lama. Email siti.rahma@example.com. customs excel.', 'cv-lama.pdf'),         // email sama: duplikat
                $this->cvDocx('Dedi Kurnia. Staff import, mahir SAP dan Excel. Kontak dedi@example.com.', 'Dedi-Kurnia-CV.docx'),
            ],
        ])->assertRedirect(route('recruitment.import'))->assertSessionHas('status', fn ($m) => str_contains($m, '2 pelamar diimpor') && str_contains($m, '1 duplikat'));

        $this->inCompany('BGT', function (): void {
            $siti = Candidate::query()->where('email_key', 'siti.rahma@example.com')->sole();
            $this->assertSame('Siti Rahma', $siti->name);                                   // dari nama berkas, "CV" dan "final" dibuang
            $this->assertSame('6281355551234', $siti->phone_e164);                          // dibaca dari isi CV
            $a = Application::query()->where('candidate_id', $siti->id)->sole();
            $this->assertSame('jobstreet', $a->source);
            $this->assertFalse($a->knockout_failed);                                        // pertanyaan belum dijawab: tidak gagal
            $this->assertNotNull($a->score);
            $this->assertSame('imported', $a->events()->reorder('id')->value('type'));
            $this->assertSame(2, Candidate::query()->count());
        });
    }

    public function test_csv_import_validates_rows_and_deduplicates(): void
    {
        $job = $this->job();
        $this->actingAs($this->hrd());

        $this->post(route('recruitment.import.store'), [
            'job_id' => $job->id, 'source' => 'jobstreet',
            'csv' => $this->csv("Nama;Email;Telepon\nAndi Wijaya;andi@example.com;0812 1111 2222\nBudi;email-rusak;0812\n;kosong@example.com;\nAndi Lagi;andi@example.com;081299990000\n"),
        ])->assertSessionHas('status', fn ($m) => str_contains($m, '1 pelamar diimpor') && str_contains($m, '1 duplikat') && str_contains($m, '1 gagal'))
            ->assertSessionHas('import_failed', fn ($f) => str_contains($f[0], 'email tidak valid'));

        $this->assertSame(1, $this->inCompany('BGT', fn () => Candidate::query()->count()));
    }

    public function test_import_validation_and_permissions(): void
    {
        $job = $this->job();
        $this->actingAs($this->hrd());

        $this->post(route('recruitment.import.store'), ['job_id' => $job->id, 'source' => 'jobstreet'])->assertSessionHasErrors('cvs');
        $this->post(route('recruitment.import.store'), ['source' => 'jobstreet', 'csv' => $this->csv("nama\nA\n")])->assertSessionHasErrors('job_id');
        $this->post(route('recruitment.import.store'), ['job_id' => $job->id, 'source' => 'jobstreet', 'csv' => $this->csv("email\nx@example.com\n")])
            ->assertSessionHas('import_failed', fn ($f) => str_contains($f[0], 'Kolom "nama"'));

        $bnx = $this->job([], 'BNX');
        $this->post(route('recruitment.import.store'), ['job_id' => $bnx->id, 'source' => 'jobstreet', 'csv' => $this->csv("nama\nA\n")])->assertNotFound();      // lowongan perusahaan lain

        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $this->actingAs($sales)->get(route('recruitment.import'))->assertForbidden();
    }
}
