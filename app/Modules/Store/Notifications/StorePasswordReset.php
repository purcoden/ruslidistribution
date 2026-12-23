<?php

namespace App\Modules\Store\Notifications;

use App\Modules\Store\Support\Shop;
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
        // The link opens the shop the account belongs to.
        $company = $notifiable->company;
        $shop = Shop::forCompany($company?->code) ?? Shop::FOOD;
        $retail = Shop::isRetail($shop);
        $url = Shop::route('app', [], $shop).'#reset?'.http_build_query(['token' => $this->token, 'email' => $notifiable->email]);
        $what = $retail ? "{$company->name} account" : 'trade account';

        return (new MailMessage)
            ->subject("Reset your {$what} password")
            ->greeting("Hi {$notifiable->name},")
            ->line("We received a request to reset the password of your {$what}.")
            ->action('Choose a new password', $url)
            ->line('The link works for 60 minutes. If you didn’t ask for this, you can ignore this email.');
    }
}
