<?php

namespace App\Modules\Pipeline\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Support\PipelineRuleException;
use App\Modules\Tasks\Models\Task;
use App\Support\CompanyContext;
use App\Support\Enums\OpportunityStage;
use App\Support\Enums\TaskPriority;
use App\Support\Enums\TaskType;
use Illuminate\Support\Facades\DB;

final class AssignLead
{
    public function __construct(private readonly CompanyContext $context, private readonly Notifier $notifier) {}

    /**
     * @throws PipelineRuleException
     */
    public function handle(Opportunity $opportunity, User $assignee): Opportunity
    {
        if ($opportunity->stage->isClosed()) {
            throw new PipelineRuleException('Lead yang sudah ditutup tidak bisa ditugaskan.', 'owner_id');
        }

        if ($assignee->membershipFor($this->context->id()) === null || ! $assignee->active) {
            throw new PipelineRuleException('Pengguna ini tidak punya akses aktif ke perusahaan ini.', 'owner_id');
        }

        $result = DB::transaction(function () use ($opportunity, $assignee): Opportunity {
            $opportunity->forceFill(['owner_id' => $assignee->getKey()])->save();

            // Customer yang belum punya owner ikut ditugaskan agar sales melihat datanya.
            // Dimuat penuh: relasi dari daftar bisa saja hanya berisi sebagian kolom.
            $customer = $opportunity->customer()->first();

            if ($customer->owner_id === null) {
                $customer->forceFill(['owner_id' => $assignee->getKey()])->save();
            }

            if ($opportunity->stage === OpportunityStage::New && $opportunity->tasks()->open()->doesntExist()) {
                $task = new Task([
                    'customer_id' => $opportunity->customer_id,
                    'opportunity_id' => $opportunity->getKey(),
                    'assignee_id' => $assignee->getKey(),
                    'type' => TaskType::Call,
                    'title' => 'Hubungi lead baru: '.$customer->name,
                    'due_at' => now()->addHours((int) config('crm.pipeline.lead_sla_hours', 4)),
                    'priority' => TaskPriority::High,
                    'origin' => 'rule:lead_assigned',
                ]);
                $task->save();
            }

            return $opportunity;
        });

        $this->notifier->send($assignee, 'lead_assigned', 'Lead baru untuk Anda', $opportunity->customer()->first()->name, '/opportunities/'.$opportunity->getKey());

        return $result;
    }
}
