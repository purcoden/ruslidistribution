<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('documents:expiring {--days=30 : Jarak hari sebelum kedaluwarsa}')]
#[Description('Beri tahu pemilik customer tentang dokumen yang segera atau sudah kedaluwarsa (sekali per dokumen)')]
class NotifyExpiringDocuments extends Command
{
    public function handle(CompanyContext $context, Notifier $notifier): int
    {
        $sent = 0;

        foreach (Company::query()->where('active', true)->get() as $company) {
            $context->using($company, function () use ($notifier, &$sent): void {
                $docs = Document::query()->expiringWithin((int) $this->option('days'))->whereNull('expiry_notified_at')
                    ->with(['customer:id,name,owner_id,branch_id,deleted_at'])->get();

                foreach ($docs as $doc) {
                    $customer = $doc->customer;
                    $recipients = $customer->owner_id ? User::query()->whereKey($customer->owner_id)->get() : $notifier->approvers('documents.delete', $customer->branch_id);
                    $when = $doc->isExpired() ? 'sudah kedaluwarsa' : 'berakhir '.$doc->expires_on->translatedFormat('j M Y');

                    $sent += $notifier->send($recipients, 'document_expiring', 'Dokumen '.$when, $customer->name.' · '.$doc->title, '/customers/'.$customer->getKey().'#dokumen');
                    $doc->forceFill(['expiry_notified_at' => now()])->save();
                }
            });
        }

        $this->info("{$sent} notifikasi dokumen dikirim.");

        return self::SUCCESS;
    }
}
