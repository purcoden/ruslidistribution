<?php

namespace Tests\Feature\Recruitment;

use App\Models\User;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\ApplicationEvent;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\JobPosting;
use App\Modules\Recruitment\Models\JobTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Support\Enums\Role;
use App\Support\RoleCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

class HrdWorkflowTest extends RecruitmentTestCase
{
    private function applied(JobPosting $job, array $override = []): Application
    {
        $this->post(route('careers.apply', ['BGT', $job->slug]), $this->applyPayload($job, $override))->assertSessionHas('applied');

        return $this->inCompany('BGT', fn () => Application::query()->latest('id')->firstOrFail());
    }

    public function test_access_follows_the_recruitment_permission(): void
    {
        $job = $this->job();
        $app = $this->applied($job);
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $director = $this->userWith(['BGT' => Role::Direksi]);
        $admin = $this->userWith(['BGT' => Role::AdminGroup]);

        foreach ([$sales, $director] as $denied) {
            $this->actingAs($denied)->get(route('recruitment.jobs.index'))->assertForbidden();
            $this->get(route('recruitment.applications.index'))->assertForbidden();
            $this->get(route('recruitment.applications.cv', $app))->assertForbidden();
            $this->post(route('recruitment.applications.stage', $app), ['stage' => 'screening'])->assertForbidden();
        }

        foreach ([$this->hrd(), $admin] as $allowed) {
            $this->actingAs($allowed)->get(route('recruitment.jobs.index'))->assertOk()->assertSee('Staff Operasional Import');
            $this->get(route('recruitment.applications.index'))->assertOk()->assertSee('Budi Santoso');
        }
    }

    public function test_company_isolation_for_hrd(): void
    {
        $bnxJob = $this->job([], 'BNX');
        $this->post(route('careers.apply', ['BNX', $bnxJob->slug]), $this->applyPayload($bnxJob))->assertSessionHas('applied');
        $bnxApp = $this->inCompany('BNX', fn () => Application::query()->sole());

        $this->actingAs($this->hrd('BGT'));
        $this->get(route('recruitment.applications.show', $bnxApp))->assertNotFound();
        $this->get(route('recruitment.applications.cv', $bnxApp))->assertNotFound();
        $this->get(route('recruitment.jobs.edit', $bnxJob))->assertNotFound();
        $this->get(route('recruitment.applications.index'))->assertOk()->assertDontSee('Budi Santoso');
    }

    public function test_hrd_creates_normalises_and_publishes_a_job_with_screening_questions(): void
    {
        $this->actingAs($this->hrd());

        $this->post(route('recruitment.jobs.store'), [
            'title' => 'Driver Trailer', 'employment_type' => 'kontrak', 'screening_mode' => 'rules', 'cv_required' => '0',
            'must_have' => "sim b2\n  trailer \n\nsim b2", 'nice_to_have' => "pelabuhan\n",
            'questions' => [
                ['label' => 'Punya SIM B2?', 'type' => 'yes_no', 'required' => '1', 'rule_answer' => 'yes'],
                ['label' => 'Pengalaman (tahun)', 'type' => 'number', 'required' => '1', 'rule_min' => '3', 'rule_max' => ''],
                ['label' => 'Domisili', 'type' => 'choice', 'options' => 'Jakarta, Bekasi, Bogor', 'rule_accept' => 'Jakarta, Mars'],
                ['label' => '', 'type' => 'text'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $job = $this->inCompany('BGT', fn () => JobPosting::query()->sole());
        $this->assertSame('draft', $job->status);
        $this->assertSame(['sim b2', 'trailer'], $job->must_have);                    // dirapikan, duplikat dibuang
        $this->assertSame(['pelabuhan'], $job->nice_to_have);
        $this->assertFalse($job->cv_required);
        $this->assertCount(3, $job->questions);                                        // baris kosong dibuang
        $this->assertSame(['answer' => 'yes'], $job->questions[0]['knockout']);
        $this->assertSame(['min' => 3], $job->questions[1]['knockout']);
        $this->assertSame(['accept' => ['Jakarta']], $job->questions[2]['knockout']);   // "Mars" bukan pilihan, dibuang
        $this->assertMatchesRegularExpression('/^q[a-z0-9]{6}$/', $job->questions[0]['key']);

        $this->get(route('careers.show', ['BGT', $job->slug]))->assertNotFound();      // draf belum tampil
        $this->post(route('recruitment.jobs.status', $job), ['status' => 'open'])->assertSessionHasNoErrors();
        $this->get(route('careers.show', ['BGT', $job->slug]))->assertOk()->assertSee('Punya SIM B2?');
        $this->post(route('recruitment.jobs.status', $job), ['status' => 'closed']);
        $this->get(route('careers.index', 'BGT'))->assertDontSee('Driver Trailer');

        $this->post(route('recruitment.jobs.template', $job), ['template_name' => 'Driver'])->assertSessionHasNoErrors();
        $this->get(route('recruitment.jobs.create', ['template' => $this->inCompany('BGT', fn () => JobTemplate::query()->value('id'))]))
            ->assertOk()->assertSee('Punya SIM B2?');
    }

    public function test_jobs_with_applicants_cannot_be_deleted(): void
    {
        $job = $this->job();
        $this->applied($job);

        $this->actingAs($this->hrd())->delete(route('recruitment.jobs.destroy', $job))->assertSessionHasErrors('job');
        $this->assertNotNull($this->inCompany('BGT', fn () => JobPosting::query()->find($job->id)));

        $empty = $this->job(['title' => 'Kosong', 'slug' => 'kosong']);
        $this->delete(route('recruitment.jobs.destroy', $empty))->assertRedirect(route('recruitment.jobs.index'));
    }

    public function test_applicants_are_ranked_and_filterable(): void
    {
        $job = $this->job();
        $this->applied($job, ['name' => 'Lolos Tinggi', 'email' => 'a@example.com', 'phone' => '081100000001']);
        $this->applied($job, ['name' => 'Gagal Syarat', 'email' => 'b@example.com', 'phone' => '081100000002', 'answers' => ['qpengalaman' => '0', 'qsiap' => 'yes']]);
        $this->applied($job, ['name' => 'Lolos Rendah', 'email' => 'c@example.com', 'phone' => '081100000003', 'cv' => $this->cvPdf('Hanya paham dasar administrasi umum dan korespondensi kantor harian.')]);

        $this->actingAs($this->hrd());
        $html = $this->get(route('recruitment.applications.index', ['job' => $job->id]))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Lolos Rendah'), strpos($html, 'Lolos Tinggi'));
        $this->assertLessThan(strpos($html, 'Gagal Syarat'), strpos($html, 'Lolos Rendah'));        // yang tidak lolos penyaring paling bawah

        $this->get(route('recruitment.applications.index', ['screening' => 'failed']))->assertSee('Gagal Syarat')->assertDontSee('Lolos Tinggi');
        $this->get(route('recruitment.applications.index', ['q' => 'c@example']))->assertSee('Lolos Rendah')->assertDontSee('Lolos Tinggi');
    }

    public function test_stage_moves_and_bulk_actions_with_email_notice(): void
    {
        $job = $this->job();
        $a = $this->applied($job);
        $b = $this->applied($job, ['name' => 'Siti', 'email' => 'siti@example.com', 'phone' => '081100000009']);
        $this->actingAs($this->hrd());

        $this->post(route('recruitment.applications.stage', $a), ['stage' => 'screening'])->assertSessionHasNoErrors();
        $this->assertSame('screening', $this->inCompany('BGT', fn () => $a->fresh()->stage));

        $this->post(route('recruitment.applications.bulk'), ['ids' => [$a->id, $b->id], 'stage' => 'rejected', 'notify' => '1'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '2 pelamar dipindah ke Ditolak') && str_contains($m, '2 email terkirim'));
        $this->inCompany('BGT', function () use ($a): void {
            $this->assertSame('rejected', $a->fresh()->stage);
            $this->assertSame(2, ApplicationEvent::query()->where('type', 'notified')->count());
        });

        $this->post(route('recruitment.applications.bulk'), ['ids' => [], 'stage' => 'rejected'])->assertSessionHasErrors('ids');
        $this->post(route('recruitment.applications.stage', $a), ['stage' => 'tidak-ada'])->assertSessionHasErrors('stage');
    }

    public function test_offer_and_hired_require_an_approved_management_decision_recorded_by_hrd(): void
    {
        $job = $this->job();
        $app = $this->applied($job);
        $this->actingAs($this->hrd());

        // Belum shortlist: keputusan belum bisa dicatat.
        $this->post(route('recruitment.applications.decision', $app), ['decision' => 'approved', 'decision_on' => now()->toDateString()])->assertSessionHasErrors('decision');

        $this->post(route('recruitment.applications.stage', $app), ['stage' => 'shortlisted']);
        $this->post(route('recruitment.applications.stage', $app), ['stage' => 'offer'])->assertSessionHasErrors('stage');
        $this->post(route('recruitment.applications.stage', $app), ['stage' => 'hired'])->assertSessionHasErrors('stage');

        $file = UploadedFile::fake()->create('persetujuan.pdf', 80, 'application/pdf');
        $this->post(route('recruitment.applications.decision', $app), ['decision' => 'approved', 'decision_on' => now()->toDateString(), 'decision_note' => 'Disetujui Pak Direktur', 'file' => $file])->assertSessionHasNoErrors();

        $fresh = $this->inCompany('BGT', fn () => $app->fresh());
        $this->assertSame('approved', $fresh->decision);
        $this->assertSame('Disetujui Pak Direktur', $fresh->decision_note);
        Storage::disk('local')->assertExists($fresh->decision_file_path);
        $this->get(route('recruitment.applications.decision-file', $app))->assertOk();

        $this->post(route('recruitment.applications.stage', $app), ['stage' => 'offer'])->assertSessionHasNoErrors();
        $this->post(route('recruitment.applications.stage', $app), ['stage' => 'hired'])->assertSessionHasNoErrors();
        $this->assertSame('hired', $this->inCompany('BGT', fn () => $app->fresh()->stage));
        $this->get(route('recruitment.applications.show', $app))->assertOk()->assertSee('Disetujui')->assertSee('Unduh bukti');
    }

    public function test_decision_validation_and_a_rejection_moves_the_candidate_to_rejected(): void
    {
        $app = $this->applied($this->job());
        $this->actingAs($this->hrd());
        $this->post(route('recruitment.applications.stage', $app), ['stage' => 'shortlisted']);

        $this->post(route('recruitment.applications.decision', $app), ['decision' => 'approved', 'decision_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('decision_on');
        $this->post(route('recruitment.applications.decision', $app), ['decision' => 'approved', 'decision_on' => now()->toDateString(), 'file' => UploadedFile::fake()->create('x.exe', 10)])->assertSessionHasErrors('file');
        $this->post(route('recruitment.applications.decision', $app), ['decision' => 'menunggu', 'decision_on' => now()->toDateString()])->assertSessionHasErrors('decision');

        $this->post(route('recruitment.applications.decision', $app), ['decision' => 'rejected', 'decision_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $this->inCompany('BGT', fn () => $app->fresh()->stage));
    }

    public function test_cv_is_served_only_to_authorised_users_with_safe_headers(): void
    {
        $app = $this->applied($this->job());

        $this->get(route('recruitment.applications.cv', $app))->assertRedirect(route('login'));
        $this->actingAs($this->hrd())->get(route('recruitment.applications.cv', $app))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_recommendation_pdf_lists_shortlisted_candidates_for_manual_signing(): void
    {
        $job = $this->job();
        $app = $this->applied($job);
        $this->actingAs($this->hrd());

        $response = $this->get(route('recruitment.jobs.recommendation', $job))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $html = view('recruitment.recommendation-pdf', [
            'job' => $job, 'company' => $this->company('BGT'), 'logo' => null, 'generatedAt' => now(),
            'palette' => ['rule' => '#087A30', 'dark' => '#0A3B1E', 'tint' => '#E8F5EC', 'tintFg' => '#05602A'],
            'applications' => collect(),
        ])->render();
        $this->assertStringContainsString('Disetujui Management', $html);
        $this->assertStringContainsString('Belum ada kandidat', $html);

        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $this->actingAs($sales)->get(route('recruitment.jobs.recommendation', $job))->assertForbidden();
        $this->assertNotNull($app);
    }

    public function test_hrd_can_erase_a_candidate_and_statistics_remain(): void
    {
        $job = $this->job();
        $app = $this->applied($job);
        $path = $this->inCompany('BGT', fn () => Candidate::query()->value('cv_path'));
        $this->actingAs($this->hrd());

        $this->delete(route('recruitment.applications.erase', $app))->assertRedirect(route('recruitment.applications.index'));
        $this->get(route('recruitment.applications.show', $app))->assertOk()->assertSee('sudah dihapus')->assertDontSee('Hasil penyaringan otomatis');

        $this->inCompany('BGT', function () use ($app, $path): void {
            $c = Candidate::query()->sole();
            $this->assertSame('Data dihapus', $c->name);
            $this->assertNull($c->email);
            $this->assertNull($c->cv_text);
            $this->assertNotNull($c->erased_at);
            Storage::disk('local')->assertMissing($path);
            $this->assertNull($app->fresh()->answers);
            $this->assertNull($app->fresh()->score);                     // skor turunan data pribadi ikut dihapus
            $this->assertNull($app->fresh()->score_breakdown);
            $this->assertSame('applied', $app->fresh()->stage);
        });

        // Orang yang sama boleh melamar lagi: datanya sudah terhapus, jadi dihitung kandidat baru.
        $this->post(route('careers.apply', ['BGT', $job->slug]), $this->applyPayload($job))->assertSessionHas('applied');
        $this->assertSame(2, $this->inCompany('BGT', fn () => Candidate::query()->count()));
    }

    public function test_retention_purge_removes_personal_data_after_the_configured_period_only(): void
    {
        $this->applied($this->job());
        $this->inCompany('BGT', fn () => RecruitmentSetting::current()->update(['retention_months' => 6]));

        $this->artisan('recruitment:purge')->assertSuccessful();
        $this->assertNull($this->inCompany('BGT', fn () => Candidate::query()->value('erased_at')));        // belum lewat

        $this->travel(7)->months();
        $this->artisan('recruitment:purge')->assertSuccessful();
        $c = $this->inCompany('BGT', fn () => Candidate::query()->sole());
        $this->assertNotNull($c->erased_at);
        $this->assertNull($c->cv_path);
        $this->assertSame(1, $this->inCompany('BGT', fn () => Application::query()->count()));            // statistik tetap
    }

    public function test_purge_keeps_hired_candidates_and_respects_unlimited_retention(): void
    {
        $app = $this->applied($this->job());
        $this->inCompany('BGT', fn () => $app->forceFill(['stage' => 'hired'])->save());
        $this->inCompany('BGT', fn () => RecruitmentSetting::current()->update(['retention_months' => 6]));
        $this->travel(12)->months();
        $this->artisan('recruitment:purge');
        $this->assertNull($this->inCompany('BGT', fn () => Candidate::query()->value('erased_at')));        // yang diterima dipertahankan

        $this->inCompany('BGT', fn () => $app->forceFill(['stage' => 'applied'])->save());
        $this->inCompany('BGT', fn () => RecruitmentSetting::current()->update(['retention_months' => null]));
        $this->artisan('recruitment:purge');
        $this->assertNull($this->inCompany('BGT', fn () => Candidate::query()->value('erased_at')));        // tanpa batas
    }

    public function test_settings_pages_and_update(): void
    {
        $this->job();
        $this->actingAs($this->hrd());

        $this->get(route('recruitment.settings'))->assertOk()->assertSee('Masa simpan data kandidat')->assertSee('/karier/BGT');
        $this->put(route('recruitment.settings.update'), ['retention_months' => 24, 'default_mode' => 'off', 'consent_text' => 'Saya setuju.', 'reject_template' => 'Maaf {nama}', 'invite_template' => 'Halo {nama}'])->assertSessionHasNoErrors();

        $s = $this->inCompany('BGT', fn () => RecruitmentSetting::current());
        $this->assertSame(24, $s->retention_months);
        $this->assertSame('off', $s->default_mode);

        $this->put(route('recruitment.settings.update'), ['retention_months' => 0, 'default_mode' => 'rules'])->assertSessionHasNoErrors();
        $this->assertNull($this->inCompany('BGT', fn () => RecruitmentSetting::current()->retention_months));
        $this->put(route('recruitment.settings.update'), ['retention_months' => 7, 'default_mode' => 'rules'])->assertSessionHasErrors('retention_months');
        $this->put(route('recruitment.settings.update'), ['retention_months' => 12, 'default_mode' => 'ai'])->assertSessionHasErrors('default_mode');     // AI belum tersedia
    }

    public function test_director_role_is_no_longer_offered_when_adding_staff_unless_already_in_use(): void
    {
        $admin = $this->userWith(['BGT' => Role::AdminGroup]);
        $this->actingAs($admin);
        $this->inCompany('BGT', fn () => $this->assertNotContains('direksi', array_column(RoleCatalog::options(), 'value')));
        $this->assertContains('manager', $this->inCompany('BGT', fn () => array_column(RoleCatalog::options(), 'value')));

        $this->userWith(['BGT' => Role::Direksi]);          // sudah ada pengguna Direksi: tetap bisa dipilih agar tidak merusak data lama
        $this->inCompany('BGT', fn () => $this->assertContains('direksi', array_column(RoleCatalog::options(), 'value')));
    }

    public function test_all_hrd_pages_render(): void
    {
        $job = $this->job();
        $app = $this->applied($job);
        $this->actingAs($this->hrd());

        foreach ([
            route('recruitment.jobs.index'), route('recruitment.jobs.create'), route('recruitment.jobs.edit', $job),
            route('recruitment.applications.index'), route('recruitment.applications.show', $app), route('recruitment.import'), route('recruitment.settings'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('recruitment.applications.show', $app))->assertSee('Hasil penyaringan otomatis')->assertSee('Keputusan management')->assertSee('Undang seleksi')->assertSee('wa.me/6281234567890', false);
        $this->get(route('recruitment.applications.index'))->assertOk()->assertSee('Rekrutmen');
        $this->assertInstanceOf(User::class, auth()->user());
    }

    public function test_view_only_users_see_no_edit_controls(): void
    {
        $job = $this->job();
        $app = $this->applied($job);
        $viewer = User::factory()->create();
        $this->company('BGT')->addMember($viewer, 'custom_hrd', $this->branchOf('BGT', 'JKT'));
        $this->inCompany('BGT', fn () => \Spatie\Permission\Models\Role::findByName('custom_hrd')->revokePermissionTo(['recruitment.update', 'recruitment.create', 'recruitment.delete']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($viewer->refresh());
        $this->get(route('recruitment.jobs.edit', $job))->assertOk()->assertDontSee('Buka lowongan')->assertDontSee('Simpan');
        $this->get(route('recruitment.applications.show', $app))->assertOk()->assertDontSee('>Pindahkan<', false)->assertDontSee('Catat keputusan');
        $this->put(route('recruitment.jobs.update', $job), ['title' => 'X', 'employment_type' => 'tetap', 'screening_mode' => 'rules'])->assertForbidden();
    }

    public function test_hrd_lands_on_applicants_and_gets_recruitment_tabs_instead_of_the_gps_button(): void
    {
        $this->actingAs($this->hrd());

        $this->get(route('dashboard'))->assertRedirect(route('recruitment.applications.index'));
        $this->get(route('recruitment.applications.index'))->assertOk()
            ->assertSee('aria-label="Lowongan"', false)->assertSee('aria-label="Pelamar"', false)->assertSee('aria-label="Pengaturan"', false)
            ->assertDontSee('GPS Check-in');

        // Role lain tidak berubah: Admin Group tetap punya dashboard dan tombol GPS.
        $this->actingAs($this->userWith(['BGT' => Role::AdminGroup]))->get(route('dashboard'))->assertOk()->assertSee('GPS Check-in')->assertDontSee('aria-label="Pengaturan"', false);
    }
}
