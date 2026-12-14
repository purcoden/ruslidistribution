<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notifikasi dalam aplikasi (tabel notifications). Selalu membawa company_id agar hanya tampil
 * di perusahaan yang bersangkutan, dan url relatif (bukan alamat luar) untuk tujuan klik.
 */
class AppNotification extends Notification
{
    public function __construct(
        public readonly int $companyId,
        public readonly string $type,
        public readonly string $title,
        public readonly ?string $body,
        public readonly ?string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'company_id' => $this->companyId,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
        ];
    }
}
