<?php

namespace App\Console\Commands;

use App\Modules\Notifications\Support\Notifier;
use App\Modules\Organization\Models\Company;
use App\Modules\Pipeline\Models\Opportunity;
use App\Support\CompanyContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('leads:overdue')]
#[Description('Beri tahu supervisor cabang tentang lead yang belum ditugaskan melewati batas waktu (sekali per lead)')]
class NotifyOverdueLeads extends Command
{
    public function handle(CompanyContext $context, Notifier $notifier): int
    {
        $sent = 0;
        $sla = (int) config('crm.pipeline.lead_sla_hours', 4);

        foreach (Company::query()->where('active', true)->get() as $company) {
            $context->using($company, function () use ($notifier, $sla, &$sent): void {
                $leads = Opportunity::query()->unassigned()->whereNull('lead_sla_notified_at')
                    ->where('created_at', '<=', now()->subHours($sla))
                    ->with('customer:id,name,deleted_at')->get();

                foreach ($leads as $lead) {
                    $sent += $notifier->send(
                        $notifier->approvers('lead_inbox.update', $lead->branch_id), 'lead_overdue',
                        'Lead belum ditugaskan lewat '.$sla.' jam', ($lead->customer?->name ?? 'Lead').' · '.$lead->title, '/leads',
                    );
                    $lead->forceFill(['lead_sla_notified_at' => now()])->save();
                }
            });
        }

        $this->info("{$sent} notifikasi lead terlambat dikirim.");

        return self::SUCCESS;
    }
}
