<?php

namespace App\Modules\Messenger\Support;

use App\Models\User;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\View;

final class MessengerScope
{
    public function __construct(private readonly Access $access, private readonly CompanyContext $context) {}

    /** @return Builder<MessengerTask> */
    public function visible(User $user): Builder
    {
        return MessengerTask::query()->when(
            $this->access->levelFor($user) === AccessLevel::Own,
            fn ($q) => $q->where(fn ($w) => $w->where('assignee_id', $user->getKey())->orWhere('requested_by', $user->getKey())),
        );
    }

    /**
     * Tugas milik messenger bisa berada di perusahaan mana pun yang ia ikuti. Pasang konteks perusahaan tugas itu
     * (hanya untuk request ini) bila pengguna memang anggota aktifnya dan messenger yang ditugaskan.
     */
    public function enterOwnTask(User $user, int $taskId): MessengerTask
    {
        $row = $this->context->unscoped(fn () => MessengerTask::query()->whereKey($taskId)->where('assignee_id', $user->getKey())->first(['id', 'company_id']));

        abort_if($row === null, 404);
        abort_unless($user->companies()->where('companies.id', $row->company_id)->exists(), 404);

        $company = Company::query()->findOrFail($row->company_id);
        $this->context->set($company);
        $user->unsetRelation('roles')->unsetRelation('permissions');
        View::share('activeCompany', $company);

        return MessengerTask::query()->with(['stops', 'requester:id,name', 'branch'])->findOrFail($taskId);
    }
}
