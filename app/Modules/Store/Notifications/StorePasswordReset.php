<?php

namespace App\Modules\Store\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StorePasswordReset extends Notification
{
    public function __construct(public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('store.app').'#reset?'.http_build_query(['token' => $this->token, 'email' => $notifiable->email]);

        return (new MailMessage)
            ->subject('Reset your trade account password')
            ->greeting("Hi {$notifiable->name},")
            ->line('We received a request to reset the password of your trade account.')
            ->action('Choose a new password', $url)
            ->line('The link works for 60 minutes. If you didn’t ask for this, you can ignore this email.');
    }
}
