<?php

namespace App\Console\Commands;

use App\Modules\Organization\Models\Company;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Support\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Menghapus data pribadi kandidat yang melewati masa simpan perusahaannya (tanpa lamaran aktif atau diterima).
 * Baris tetap ada tanpa identitas agar statistik tahap, sumber, dan tanggal tetap utuh.
 */
class PurgeRecruitmentData extends Command
{
    protected $signature = 'recruitment:purge';

    protected $description = 'Hapus data kandidat yang melewati masa simpan';

    public function handle(CompanyContext $context): int
    {
        $total = 0;

        foreach (Company::query()->get() as $company) {
            $total += $context->using($company, fn () => $this->purge());
        }

        $this->info("Data kandidat dihapus: $total");

        return self::SUCCESS;
    }

    private function purge(): int
    {
        $months = RecruitmentSetting::query()->value('retention_months');

        if (! $months) {
            return 0;       // kosong atau 0 = disimpan tanpa batas
        }

        $cutoff = now()->subMonths((int) $months);
        $count = 0;

        Candidate::query()->whereNull('erased_at')->where('created_at', '<', $cutoff)
            ->whereDoesntHave('applications', fn ($a) => $a->where(fn ($w) => $w->where('updated_at', '>=', $cutoff)->orWhere('stage', 'hired')))
            ->each(function (Candidate $c) use (&$count): void {
                $this->erase($c);
                $count++;
            });

        return $count;
    }

    /** Dipakai juga untuk permintaan hapus data dari kandidat (lewat HRD). */
    public static function erase(Candidate $candidate): void
    {
        $candidate->cv_path && Storage::disk('local')->delete($candidate->cv_path);

        foreach ($candidate->applications()->get() as $application) {
            $application->decision_file_path && Storage::disk('local')->delete($application->decision_file_path);
            $application->forceFill(['answers' => null, 'notes' => null, 'ai_summary' => null, 'decision_note' => null, 'decision_file_path' => null, 'knockout_reasons' => null, 'knockout_failed' => false, 'score' => null, 'score_breakdown' => null])->save();
        }

        $candidate->forceFill([
            'name' => 'Data dihapus', 'email' => null, 'email_key' => null, 'phone_e164' => null, 'cv_path' => null, 'cv_original_name' => null,
            'cv_mime' => null, 'cv_size' => null, 'cv_hash' => null, 'cv_text' => null, 'cv_unreadable' => false, 'erased_at' => now(),
        ])->save();
    }
}
