<?php

namespace Database\Seeders;

use App\Console\Commands\PurgeRecruitmentData;
use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Modules\Recruitment\Actions\ApplyToJob;
use App\Modules\Recruitment\Actions\MoveApplication;
use App\Modules\Recruitment\Actions\RecordDecision;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\JobPosting;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Support\ScreeningEvaluator;
use App\Support\CompanyContext;
use Illuminate\Database\Seeder;

/**
 * Data contoh Rekrutmen untuk PT Bina Global Transport: dua lowongan terbuka, satu draf, satu ditutup, belasan pelamar
 * dengan semua tahap, lolos/tidak lolos penyaring, CV tidak terbaca, keputusan management, dan satu kandidat terhapus.
 * Jalankan:  php artisan db:seed --class=RecruitmentDemoSeeder   (aman diulang; dilewati bila sudah ada)
 * Akun HRD: demo.hrd@binagroup.test / Demo12345!
 */
class RecruitmentDemoSeeder extends Seeder
{
    public function run(CompanyContext $context): void
    {
        $bgt = Company::query()->where('code', 'BGT')->first();
        $hrd = User::query()->where('email', 'demo.hrd@binagroup.test')->first();

        if ($bgt === null || $hrd === null) {
            $this->command?->error('Jalankan DemoDataSeeder atau MessengerDemoSeeder dulu (akun HRD).');

            return;
        }

        $context->using($bgt, function () use ($hrd): void {
            if (JobPosting::query()->where('slug', 'like', 'demo-%')->exists()) {
                $this->command?->info('Data contoh rekrutmen sudah ada, dilewati.');

                return;
            }

            mt_srand(20261119);
            RecruitmentSetting::current()->update(['retention_months' => 12]);
            $this->seed($hrd);
            $this->command?->info('Data contoh rekrutmen dibuat. Halaman karier: /karier/BGT');
        });
    }

    private function seed(User $hrd): void
    {
        $import = $this->job('Staff Operasional Import', 'demo-staff-operasional-import', ['customs|bea cukai|ppjk', 'excel', 'dokumen import|bl|packing list'], ['bahasa inggris|english', 'sap', 'trucking']);
        $driver = $this->job('Driver Trailer', 'demo-driver-trailer', ['sim b2|sim b2 umum', 'trailer|kontainer'], ['pelabuhan|priok', 'gps'], [
            ['key' => 'qsimb2', 'label' => 'Punya SIM B2 Umum yang masih berlaku?', 'type' => 'yes_no', 'required' => true, 'options' => [], 'knockout' => ['answer' => 'yes']],
            ['key' => 'qthn', 'label' => 'Pengalaman mengemudi trailer (tahun)', 'type' => 'number', 'required' => true, 'options' => [], 'knockout' => ['min' => 2]],
            ['key' => 'qkota', 'label' => 'Domisili', 'type' => 'choice', 'required' => true, 'options' => ['Jakarta Utara', 'Bekasi', 'Tangerang', 'Lainnya'], 'knockout' => ['accept' => ['Jakarta Utara', 'Bekasi', 'Tangerang']]],
        ], cvRequired: false, auto: true);
        $this->job('Finance Staff', 'demo-finance-staff', ['akuntansi', 'pajak'], [], [], status: 'draft');
        $this->job('Admin Gudang (sudah terisi)', 'demo-admin-gudang', ['inventory|stok', 'excel'], [], [], status: 'closed');

        $apply = app(ApplyToJob::class);
        $move = app(MoveApplication::class);
        $record = app(RecordDecision::class);

        $people = [
            ['Rina Kusuma', 'rina.kusuma', ['qexp' => '5', 'qsiap' => 'yes'], 'Staff import 5 tahun. Menguasai customs clearance, PPJK, Excel, dokumen import: BL dan packing list. English aktif, SAP.', 'shortlisted', 'approved'],
            ['Agus Setiawan', 'agus.setiawan', ['qexp' => '3', 'qsiap' => 'yes'], 'Pengalaman customs 3 tahun, mahir excel, packing list dan BL. Trucking dan koordinasi pelabuhan.', 'interview', null],
            ['Maya Putri', 'maya.putri', ['qexp' => '2', 'qsiap' => 'yes'], 'Admin logistik. Excel menengah, membuat dokumen import sederhana.', 'screening', null],
            ['Doni Pratama', 'doni.pratama', ['qexp' => '1', 'qsiap' => 'yes'], 'Fresh graduate, belajar customs dan Excel di kampus.', 'applied', null],
            ['Lestari Wulandari', 'lestari.w', ['qexp' => '6', 'qsiap' => 'no'], 'Berpengalaman 6 tahun import, customs, excel, SAP. Tidak bersedia ditempatkan di Jakarta.', 'applied', null],
            ['Hendra Gunawan', 'hendra.g', ['qexp' => '4', 'qsiap' => 'yes'], 'Customs broker 4 tahun, ppjk, excel, english, SAP.', 'offer', 'approved'],
            ['Wawan Setiadi', 'wawan.s', ['qexp' => '4', 'qsiap' => 'yes'], 'Staff dokumen import: bl, packing list, customs. Excel.', 'rejected', 'rejected'],
        ];

        foreach ($people as $i => [$name, $slug, $answers, $cv, $stage, $decision]) {
            $application = $apply->handle($import, [
                'name' => $name, 'email' => $slug.'@contoh.test', 'phone' => '08121'.sprintf('%06d', 100000 + $i * 137), 'answers' => $answers, 'consent' => true,
            ], null, ['web', 'web', 'jobstreet', 'web', 'jobstreet', 'web', 'web'][$i]);
            $this->giveCv($application, $cv);
            $this->progress($application, $import, $stage, $decision, $hrd, $move, $record);
        }

        // Lowongan driver: satu lolos, dua gagal penyaring (otomatis ditolak), satu CV tidak terbaca.
        foreach ([
            ['Slamet Riyadi', 'slamet.r', ['qsimb2' => 'yes', 'qthn' => '8', 'qkota' => 'Jakarta Utara'], 'Driver trailer 8 tahun, SIM B2 Umum, hafal area pelabuhan Priok, kontainer 40ft, GPS.'],
            ['Joko Anwar', 'joko.a', ['qsimb2' => 'no', 'qthn' => '3', 'qkota' => 'Bekasi'], 'Driver 3 tahun.'],
            ['Eko Prasetyo', 'eko.p', ['qsimb2' => 'yes', 'qthn' => '1', 'qkota' => 'Lainnya'], 'Driver pengalaman 1 tahun.'],
            ['Tono Sutrisno', 'tono.s', ['qsimb2' => 'yes', 'qthn' => '5', 'qkota' => 'Tangerang'], null],
        ] as $i => [$name, $slug, $answers, $cv]) {
            $application = $apply->handle($driver, ['name' => $name, 'email' => $slug.'@contoh.test', 'phone' => '08131'.sprintf('%06d', 200000 + $i * 211), 'answers' => $answers, 'consent' => true], null, 'web');
            $cv !== null ? $this->giveCv($application, $cv) : $application->candidate->forceFill(['cv_unreadable' => true])->save();
        }

        // Satu kandidat sudah menghapus datanya (permintaan kandidat).
        $gone = $apply->handle($import, ['name' => 'Akan Dihapus', 'email' => 'dihapus@contoh.test', 'phone' => '081399990000', 'answers' => ['qexp' => '3', 'qsiap' => 'yes'], 'consent' => true], null, 'web');
        PurgeRecruitmentData::erase($gone->candidate);
    }

    /** @param list<string> $must @param list<string> $nice @param list<array<string, mixed>> $questions */
    private function job(string $title, string $slug, array $must, array $nice, ?array $questions = null, string $status = 'open', bool $cvRequired = true, bool $auto = false): JobPosting
    {
        return JobPosting::query()->create([
            'title' => $title, 'slug' => $slug, 'employment_type' => 'tetap', 'location' => 'Jakarta Utara', 'status' => $status,
            'published_at' => $status === 'draft' ? null : now()->subDays(12), 'screening_mode' => 'rules', 'cv_required' => $cvRequired, 'auto_reject_knockout' => $auto,
            'description' => "Bertanggung jawab atas pekerjaan {$title} di PT Bina Global Transport.\nBekerja sama dengan tim operasional dan customer.",
            'requirements' => "Pendidikan minimal SMA/SMK atau D3.\nTeliti, disiplin, dan siap bekerja dalam tim.",
            'must_have' => $must, 'nice_to_have' => $nice,
            'questions' => $questions ?? [
                ['key' => 'qexp', 'label' => 'Pengalaman di bidang terkait (tahun)', 'type' => 'number', 'required' => true, 'options' => [], 'knockout' => ['min' => 2]],
                ['key' => 'qsiap', 'label' => 'Bersedia ditempatkan di Jakarta?', 'type' => 'yes_no', 'required' => true, 'options' => [], 'knockout' => ['answer' => 'yes']],
            ],
        ]);
    }

    /** Teks CV contoh (tanpa berkas) agar kata kunci bisa dinilai, lalu skor dihitung ulang. */
    private function giveCv(Application $application, string $text): void
    {
        $application->candidate->forceFill(['cv_text' => $text, 'cv_unreadable' => false])->save();
        $result = app(ScreeningEvaluator::class)->evaluate($application->job, (array) $application->answers, $text);
        $application->forceFill(['score' => $result['score'], 'score_breakdown' => $result['breakdown']])->save();
    }

    private function progress(Application $application, JobPosting $job, string $stage, ?string $decision, User $hrd, MoveApplication $move, RecordDecision $record): void
    {
        $path = match ($stage) {
            'screening' => ['screening'],
            'interview' => ['screening', 'shortlisted', 'interview'],
            'shortlisted' => ['screening', 'shortlisted'],
            'offer' => ['screening', 'shortlisted'],
            'rejected' => ['screening', 'shortlisted'],
            default => [],
        };

        foreach ($path as $step) {
            $move->handle($application, $step, $hrd);
        }

        if ($decision !== null) {
            $record->handle($application, $hrd, $decision, now()->subDays(2)->toDateString(), $decision === 'approved' ? 'Disetujui direksi, lembar bertanda tangan sudah diterima HRD.' : 'Belum sesuai kebutuhan saat ini.');
        }

        $stage === 'offer' && $move->handle($application, 'offer', $hrd);
    }
}
