<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\ApplicationEvent;
use App\Modules\Recruitment\Support\RecruitmentRuleException;
use App\Support\CompanyContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mencatat keputusan management yang diambil di luar aplikasi (tanda tangan di Paket Rekomendasi),
 * lengkap dengan tanggal dan bukti scan atau foto. Management tidak punya akun; HRD yang mencatat.
 */
final class RecordDecision
{
    public function __construct(private readonly MoveApplication $move, private readonly CompanyContext $context) {}

    /** @throws RecruitmentRuleException */
    public function handle(Application $application, User $by, string $decision, string $date, ?string $note, ?UploadedFile $file = null): void
    {
        if (! array_key_exists($decision, Application::DECISIONS)) {
            throw new RecruitmentRuleException('Keputusan tidak dikenal.', 'decision');
        }

        if (! in_array($application->stage, Application::RECOMMENDED_STAGES, true)) {
            throw new RecruitmentRuleException('Keputusan management dicatat setelah kandidat masuk Shortlist.', 'decision');
        }

        $path = $application->decision_file_path;

        if ($file) {
            $path && Storage::disk('local')->delete($path);
            $path = 'recruitment/'.$this->context->id().'/decisions/'.Str::uuid().'.'.mb_strtolower($file->getClientOriginalExtension() ?: 'pdf');
            Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        }

        $application->forceFill([
            'decision' => $decision, 'decision_on' => $date, 'decision_note' => $note, 'decision_file_path' => $path, 'decision_by' => $by->getKey(),
        ])->save();

        ApplicationEvent::query()->create([
            'application_id' => $application->getKey(), 'user_id' => $by->getKey(), 'type' => 'decision',
            'note' => Application::DECISIONS[$decision].' (diputuskan '.$date.')'.($note ? ': '.$note : ''), 'meta' => ['decision' => $decision],
        ]);

        // Ditolak management: kandidat langsung ke tahap Ditolak tanpa mengirim pesan; HRD memutuskan kapan memberi tahu.
        $decision === 'rejected' && $this->move->handle($application, 'rejected', $by);
    }
}
