<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-app notification shown under the bell. Kinds: user, role, company, security, stock, purchasing.
 */
class SystemNotification extends Notification
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $kind = 'user',
        public readonly ?string $url = null,
        public readonly ?int $companyId = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'kind' => $this->kind, 'url' => $this->url, 'company_id' => $this->companyId];
    }
}
