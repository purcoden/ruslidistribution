<?php

namespace Tests\Feature\Recruitment;

use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\JobPosting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class CareerApplyTest extends RecruitmentTestCase
{
    public function test_career_pages_are_public_and_show_only_open_jobs_of_that_company(): void
    {
        $open = $this->job();
        $this->job(['title' => 'Draf Rahasia', 'slug' => 'draf-rahasia', 'status' => 'draft']);
        $this->job(['title' => 'Sudah Tutup', 'slug' => 'sudah-tutup', 'status' => 'closed']);
        $this->job(['title' => 'Kedaluwarsa', 'slug' => 'kedaluwarsa', 'closes_on' => now()->subDay()->toDateString()]);
        $this->job(['title' => 'Milik Binex', 'slug' => 'milik-binex'], 'BNX');

        $this->get(route('careers.index', 'BGT'))->assertOk()->assertSee('Staff Operasional Import')->assertSee('PT Bina Global Transport')
            ->assertDontSee('Draf Rahasia')->assertDontSee('Sudah Tutup')->assertDontSee('Kedaluwarsa')->assertDontSee('Milik Binex');
        $this->get(route('careers.index', 'bgt'))->assertOk();            // kode tidak peka huruf besar
        $this->get(route('careers.show', ['BGT', $open->slug]))->assertOk()->assertSee('Lamar posisi ini')->assertSee('Pengalaman minimal (tahun)')->assertSee('name="website"', false);
        $this->get(route('careers.show', ['BGT', 'draf-rahasia']))->assertNotFound();
        $this->get(route('careers.show', ['BNX', $open->slug]))->assertNotFound();       // lowongan BGT tidak bocor ke halaman BNX
        $this->get(route('careers.index', 'XXX'))->assertNotFound();
    }

    public function test_applying_stores_candidate_cv_score_and_consent(): void
    {
        $job = $this->job();

        $this->apply($job)->assertRedirect(route('careers.show', ['BGT', $job->slug]))->assertSessionHas('applied');

        $this->inCompany('BGT', function () use ($job): void {
            $c = Candidate::query()->sole();
            $a = Application::query()->sole();

            $this->assertSame('Budi Santoso', $c->name);
            $this->assertSame('budi@example.com', $c->email_key);
            $this->assertSame('6281234567890', $c->phone_e164);
            $this->assertNotNull($c->consent_at);
            $this->assertFalse($c->cv_unreadable);
            $this->assertStringContainsString('customs clearance', $c->cv_text);
            Storage::disk('local')->assertExists($c->cv_path);
            $this->assertNotNull($c->cv_hash);

            $this->assertSame($job->id, $a->job_id);
            $this->assertSame('applied', $a->stage);
            $this->assertSame('web', $a->source);
            $this->assertFalse($a->knockout_failed);
            $this->assertSame(100, $a->score);              // semua kata kunci cocok dan semua jawaban lolos
            $this->assertSame(['3', 'yes'], array_values($a->answers));
            $this->assertSame(['applied', 'screened'], $a->events()->reorder('id')->pluck('type')->all());
        });
    }

    public function test_failed_knockout_is_flagged_but_not_rejected_by_default(): void
    {
        $job = $this->job();

        $this->apply($job, ['answers' => ['qpengalaman' => '1', 'qsiap' => 'no']])->assertSessionHas('applied');

        $this->inCompany('BGT', function (): void {
            $a = Application::query()->sole();
            $this->assertTrue($a->knockout_failed);
            $this->assertCount(2, $a->knockout_reasons);
            $this->assertSame('applied', $a->stage);          // hanya ditandai
        });
    }

    public function test_auto_reject_is_opt_in_per_job_and_emails_the_candidate(): void
    {
        $job = $this->job(['auto_reject_knockout' => true]);

        $this->apply($job, ['answers' => ['qpengalaman' => '0', 'qsiap' => 'yes']])->assertSessionHas('applied');

        $this->inCompany('BGT', function (): void {
            $a = Application::query()->sole();
            $this->assertSame('rejected', $a->stage);
            $this->assertTrue($a->events()->where('type', 'stage')->exists());
            $this->assertTrue($a->events()->where('type', 'notified')->exists());       // email penolakan terkirim dan tercatat
        });
    }

    public function test_validation_consent_cv_and_file_type(): void
    {
        $job = $this->job();

        $this->apply($job, ['consent' => null])->assertSessionHasErrors('consent');
        $this->apply($job, ['cv' => null])->assertSessionHasErrors('cv');
        $this->apply($job, ['cv' => $this->textFileAs('virus.exe')])->assertSessionHasErrors('cv');
        $this->apply($job, ['cv' => $this->textFileAs('menyamar.pdf', '<?php echo 1;')])->assertSessionHasErrors('cv');     // isi bukan PDF walau namanya .pdf
        $this->apply($job, ['answers' => ['qpengalaman' => 'banyak', 'qsiap' => 'mungkin']])->assertSessionHasErrors(['answers.qpengalaman', 'answers.qsiap']);
        $this->apply($job, ['email' => 'bukan-email'])->assertSessionHasErrors('email');

        $this->assertSame(0, $this->inCompany('BGT', fn () => Application::query()->count()));
    }

    public function test_honeypot_creates_nothing_but_looks_successful(): void
    {
        $job = $this->job();

        $this->apply($job, ['website' => 'http://spam.test'])->assertSessionHas('applied');

        $this->assertSame(0, $this->inCompany('BGT', fn () => Candidate::query()->count()));
    }

    public function test_closed_job_rejects_applications(): void
    {
        $job = $this->job(['status' => 'closed']);

        $this->apply($job)->assertSessionHasErrors('job');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Application::query()->count()));
    }

    public function test_same_person_cannot_apply_twice_to_one_job_but_can_to_another(): void
    {
        $a = $this->job();
        $b = $this->job(['title' => 'Staff Admin', 'slug' => JobPosting::makeSlug('Staff Admin')]);

        $this->apply($a)->assertSessionHas('applied');
        $this->apply($a, ['cv' => $this->cvPdf('CV lain')])->assertSessionHasErrors('email');       // email sama, lowongan sama
        $this->apply($a, ['email' => 'lain@example.com', 'phone' => '0812-3456-7890'])->assertSessionHasErrors('email');   // HP sama
        $this->apply($b)->assertSessionHas('applied');

        $this->inCompany('BGT', function (): void {
            $this->assertSame(1, Candidate::query()->count());                // satu orang, dua lamaran
            $this->assertSame(2, Application::query()->count());
        });
    }

    public function test_candidate_pools_are_separate_per_company(): void
    {
        $bgt = $this->job();
        $bnx = $this->job([], 'BNX');

        $this->apply($bgt)->assertSessionHas('applied');
        $this->apply($bnx, [], 'BNX')->assertSessionHas('applied');

        $this->assertSame(1, $this->inCompany('BGT', fn () => Candidate::query()->count()));
        $this->assertSame(1, $this->inCompany('BNX', fn () => Candidate::query()->count()));
        $this->assertNotSame($this->inCompany('BGT', fn () => Candidate::query()->value('id')), $this->inCompany('BNX', fn () => Candidate::query()->value('id')));

        // Lowongan perusahaan lain tidak bisa dilamar lewat halaman perusahaan ini.
        $this->post(route('careers.apply', ['BNX', $bgt->slug]), $this->applyPayload($bgt))->assertNotFound();
    }

    public function test_docx_cv_is_read_and_an_unreadable_cv_is_flagged_for_manual_review(): void
    {
        $job = $this->job();

        $this->apply($job, ['cv' => $this->cvDocx('Ahli customs dan Excel, bahasa inggris lancar. Pengalaman import export 5 tahun.')])->assertSessionHas('applied');
        $this->inCompany('BGT', function (): void {
            $c = Candidate::query()->sole();
            $this->assertStringContainsString('customs', $c->cv_text);
            $this->assertFalse($c->cv_unreadable);
        });

        $this->apply($job, ['email' => 'scan@example.com', 'phone' => '081355550000', 'cv' => $this->blankPdf()])->assertSessionHas('applied');
        $this->inCompany('BGT', function (): void {
            $c = Candidate::query()->where('email_key', 'scan@example.com')->sole();
            $this->assertTrue($c->cv_unreadable);
            $this->assertNull($c->cv_text);
            $a = Application::query()->where('candidate_id', $c->id)->sole();
            $this->assertTrue($a->score_breakdown['cv_unreadable']);
        });
    }

    private function textFileAs(string $name, string $content = 'x'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'tf');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, str_ends_with($name, '.pdf') ? 'application/pdf' : 'application/octet-stream', null, true);
    }
}
