<?php

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\ApplicationEvent;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\JobPosting;
use App\Modules\Recruitment\Support\CandidateMessage;
use App\Modules\Recruitment\Support\CvTextExtractor;
use App\Modules\Recruitment\Support\RecruitmentRuleException;
use App\Modules\Recruitment\Support\ScreeningEvaluator;
use App\Support\CompanyContext;
use App\Support\PhoneNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Satu pintu untuk lamaran dari halaman karier, import CV, dan import CSV.
 *
 * Kandidat per perusahaan dikenali dari email, lalu nomor HP, lalu isi CV (hash), sehingga pelamar yang sama
 * tidak jadi dua baris. Satu kandidat tidak bisa melamar dua kali ke lowongan yang sama.
 */
final class ApplyToJob
{
    public function __construct(
        private readonly CvTextExtractor $extractor,
        private readonly ScreeningEvaluator $screening,
        private readonly CandidateMessage $messages,
        private readonly CompanyContext $context,
    ) {}

    /**
     * @param  array{name: string, email?: ?string, phone?: ?string, answers?: array<string, mixed>, consent?: bool}  $data
     *
     * @throws RecruitmentRuleException
     */
    public function handle(JobPosting $job, array $data, ?UploadedFile $cv = null, string $source = 'web', ?int $userId = null, bool $imported = false): Application
    {
        $emailKey = Candidate::emailKey($data['email'] ?? null);
        $phone = PhoneNumber::normalize($data['phone'] ?? null);
        $hash = $cv ? hash_file('sha256', $cv->getRealPath()) : null;

        return DB::transaction(function () use ($job, $data, $cv, $source, $userId, $imported, $emailKey, $phone, $hash): Application {
            $candidate = $this->findCandidate($emailKey, $phone, $hash);

            if ($candidate && ! $candidate->isErased() && Application::query()->where('job_id', $job->getKey())->where('candidate_id', $candidate->getKey())->exists()) {
                throw new RecruitmentRuleException('Anda sudah pernah melamar posisi ini.', 'email');
            }

            $candidate ??= new Candidate;
            $revived = $candidate->exists && $candidate->isErased();

            $candidate->fill([
                'name' => $revived || blank($candidate->name) ? trim($data['name']) : $candidate->name,
                'email' => filled($data['email'] ?? null) ? trim($data['email']) : ($revived ? null : $candidate->email),
                'email_key' => $emailKey ?? ($revived ? null : $candidate->email_key),
                'phone_e164' => $phone ?? ($revived ? null : $candidate->phone_e164),
                'erased_at' => null,
            ]);

            ! empty($data['consent']) && $candidate->consent_at = now();

            if ($cv) {
                $this->attachCv($candidate, $cv, $hash);
            }

            $candidate->save();

            $result = $this->screening->evaluate($job, (array) ($data['answers'] ?? []), $candidate->cv_text, $imported);

            $application = Application::query()->create([
                'job_id' => $job->getKey(), 'candidate_id' => $candidate->getKey(), 'stage' => 'applied', 'source' => $source,
                'answers' => $data['answers'] ?? null, 'knockout_failed' => $result['knockout_failed'], 'knockout_reasons' => $result['reasons'] ?: null,
                'score' => $result['score'], 'score_breakdown' => $result['breakdown'], 'applied_at' => now(), 'stage_changed_at' => now(),
            ]);

            ApplicationEvent::query()->create([
                'application_id' => $application->getKey(), 'user_id' => $userId, 'type' => $imported ? 'imported' : 'applied',
                'note' => $imported ? 'Diimpor ('.(Application::SOURCES[$source] ?? $source).')' : 'Melamar lewat '.(Application::SOURCES[$source] ?? $source),
            ]);

            if ($job->screening_mode !== 'off') {
                ApplicationEvent::query()->create([
                    'application_id' => $application->getKey(), 'type' => 'screened',
                    'note' => ($result['score'] !== null ? 'Skor '.$result['score'].'. ' : '').($result['knockout_failed'] ? 'Tidak lolos penyaring: '.implode('; ', $result['reasons']) : 'Lolos penyaring.'),
                ]);
            }

            // Hanya bila HRD mengaktifkannya untuk lowongan ini; default-nya kandidat cuma ditandai.
            if ($job->auto_reject_knockout && $result['knockout_failed'] && ! $imported) {
                $application->forceFill(['stage' => 'rejected', 'stage_changed_at' => now()])->save();
                ApplicationEvent::query()->create(['application_id' => $application->getKey(), 'type' => 'stage', 'note' => 'Otomatis ke Ditolak (tidak lolos penyaring)']);
                DB::afterCommit(fn () => $this->messages->sendEmail($application, 'reject'));
            }

            return $application;
        });
    }

    private function findCandidate(?string $emailKey, ?string $phone, ?string $hash): ?Candidate
    {
        return ($emailKey ? Candidate::query()->where('email_key', $emailKey)->first() : null)
            ?? ($phone ? Candidate::query()->where('phone_e164', $phone)->first() : null)
            ?? ($hash ? Candidate::query()->where('cv_hash', $hash)->first() : null);
    }

    private function attachCv(Candidate $candidate, UploadedFile $cv, ?string $hash): void
    {
        $ext = mb_strtolower($cv->getClientOriginalExtension() ?: $cv->guessExtension() ?: 'pdf');
        $path = 'recruitment/'.$this->context->id().'/cv/'.Str::uuid().'.'.$ext;
        Storage::disk('local')->putFileAs(dirname($path), $cv, basename($path));

        $text = $this->extractor->extract(Storage::disk('local')->path($path), $ext);

        $candidate->cv_path && Storage::disk('local')->delete($candidate->cv_path);
        $candidate->fill([
            'cv_path' => $path, 'cv_original_name' => mb_substr($cv->getClientOriginalName(), 0, 190), 'cv_mime' => (string) $cv->getMimeType(),
            'cv_size' => (int) $cv->getSize(), 'cv_hash' => $hash, 'cv_text' => $text, 'cv_unreadable' => $text === null,
        ]);
    }
}
