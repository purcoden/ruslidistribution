<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\ApplicationEvent;
use App\Modules\Recruitment\Support\CandidateMessage;
use App\Modules\Recruitment\Support\RecruitmentRuleException;

/**
 * Pindah tahap lamaran. Offer dan Diterima hanya setelah keputusan management (diputuskan di luar aplikasi)
 * dicatat sebagai Disetujui, agar keputusan akhir tidak terlewat.
 */
final class MoveApplication
{
    public function __construct(private readonly CandidateMessage $messages) {}

    /**
     * @return bool true bila pesan email ke kandidat ikut terkirim
     *
     * @throws RecruitmentRuleException
     */
    public function handle(Application $application, string $stage, ?User $by = null, bool $notify = false): bool
    {
        if (! array_key_exists($stage, Application::STAGES)) {
            throw new RecruitmentRuleException('Tahap tidak dikenal.');
        }

        if ($application->stage === $stage) {
            return false;
        }

        if (in_array($stage, ['offer', 'hired'], true) && $application->decision !== 'approved') {
            throw new RecruitmentRuleException('Catat keputusan management "Disetujui" dulu sebelum ke tahap '.Application::STAGES[$stage].'.');
        }

        $from = $application->stage;
        $application->forceFill(['stage' => $stage, 'stage_changed_at' => now()])->save();

        ApplicationEvent::query()->create([
            'application_id' => $application->getKey(), 'user_id' => $by?->getKey(), 'type' => 'stage',
            'note' => Application::STAGES[$from].' → '.Application::STAGES[$stage], 'meta' => ['from' => $from, 'to' => $stage],
        ]);

        $kind = match ($stage) {
            'rejected' => 'reject',
            'interview' => 'invite',
            default => null,
        };

        return $notify && $kind !== null && $this->messages->sendEmail($application, $kind, $by?->getKey());
    }
}
