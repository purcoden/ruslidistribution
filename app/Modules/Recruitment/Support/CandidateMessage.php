<?php

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\ApplicationEvent;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Support\CompanyContext;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Pesan ke kandidat dari template pengaturan: placeholder {nama}, {posisi}, {perusahaan}. Email terkirim atau tautan WhatsApp. */
final class CandidateMessage
{
    public const KINDS = ['reject' => 'Penolakan', 'invite' => 'Undangan seleksi'];

    public function __construct(private readonly CompanyContext $context) {}

    public function body(Application $application, string $kind): string
    {
        $settings = RecruitmentSetting::current();
        $template = $kind === 'invite' ? $settings->inviteTemplate() : $settings->rejectTemplate();
        $application->loadMissing(['candidate', 'job']);

        return strtr($template, [
            '{nama}' => $application->candidate->name,
            '{posisi}' => $application->job->title,
            '{perusahaan}' => $this->context->current()->name,
        ]);
    }

    public function subject(Application $application): string
    {
        $application->loadMissing('job');

        return 'Lamaran '.$application->job->title.' · '.$this->context->current()->name;
    }

    public function whatsappUrl(Application $application, string $kind): ?string
    {
        $application->loadMissing('candidate');

        return $application->candidate->isErased() ? null : $application->candidate->whatsappUrl($this->body($application, $kind));
    }

    /** Kirim lewat email bila kandidat punya email. Kegagalan tidak menghentikan proses: dikembalikan false. */
    public function sendEmail(Application $application, string $kind, ?int $userId = null): bool
    {
        $application->loadMissing('candidate');
        $email = $application->candidate->email;

        if (blank($email) || $application->candidate->isErased()) {
            return false;
        }

        try {
            $body = $this->body($application, $kind);
            $subject = $this->subject($application);
            Mail::raw($body, fn ($m) => $m->to($email)->subject($subject));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        ApplicationEvent::query()->create(['application_id' => $application->getKey(), 'user_id' => $userId, 'type' => 'notified', 'note' => (self::KINDS[$kind] ?? $kind).' dikirim lewat email', 'meta' => ['kind' => $kind]]);

        return true;
    }
}
