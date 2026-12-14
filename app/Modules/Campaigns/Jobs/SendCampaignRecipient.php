<?php

namespace App\Modules\Campaigns\Jobs;

use App\Modules\Campaigns\Support\RecipientSender;
use App\Support\CompanyContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Satu kali percobaan per penerima: mengulang bisa menggandakan pesan. Yang gagal dikirim ulang manual.
 */
class SendCampaignRecipient implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $companyId, public readonly int $recipientId) {}

    public function handle(CompanyContext $context, RecipientSender $sender): void
    {
        $context->using($this->companyId, fn () => $sender->send($this->recipientId));
    }
}
