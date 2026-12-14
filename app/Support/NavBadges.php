<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Customers\Models\DuplicateCandidate;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\RateInquiry;
use App\Modules\Tasks\Models\Task;
use App\Modules\Visits\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * Angka kecil di menu samping/tab: pekerjaan yang menunggu pengguna ini di perusahaan aktif.
 * Hanya dihitung untuk menu yang boleh diakses, dan selalu dibatasi cakupan data pengguna.
 */
final class NavBadges
{
    public function __construct(private readonly Access $access) {}

    /**
     * @return array<string, int> kunci = nama rute menu
     */
    public function for(User $user): array
    {
        $own = $this->access->levelFor($user) === AccessLevel::Own;
        $badges = [];

        if ($user->can('customers.view') && ! $own) {
            $badges['customers.index'] = DuplicateCandidate::query()->whereNull('decision')->count();
        }

        if ($user->can('lead_inbox.view') && ! $own) {
            $badges['leads.inbox'] = Opportunity::query()->unassigned()->count();
        }

        if ($user->can('rate_inquiries.view')) {
            $badges['rate-inquiries.index'] = $this->access->scopeVisible(RateInquiry::query(), $user, 'requested_by')->where('status', 'open')->count();
        }

        if ($user->can('quotations.view')) {
            $badges['quotations.index'] = $this->access->scopeVisible(Quotation::query(), $user)->where('status', 'pending_approval')->count();
        }

        if ($user->can('visits.view')) {
            $visits = $this->access->scopeVisible(Visit::query(), $user, 'user_id');
            $badges['visits.index'] = $own
                ? (clone $visits)->whereBetween('scheduled_at', [CarbonImmutable::now()->startOfDay(), CarbonImmutable::now()->endOfDay()])->where('status', '!=', 'cancelled')->count()
                : (clone $visits)->where(fn ($q) => $q->where('approval', 'pending')->orWhere('review', 'pending'))->count();
        }

        if ($user->can('wa_inbox.view')) {
            $messages = WaMessage::query()->whereNull('handled_at');
            $badges['wa-inbox.index'] = $own
                ? $messages->whereHas('waNumber', fn ($n) => $n->where('user_id', $user->getKey()))->count()
                : $messages->count();
        }

        if ($user->can('tasks.view')) {
            $badges['tasks.index'] = Task::query()->open()->where('assignee_id', $user->getKey())->where('due_at', '<=', CarbonImmutable::now()->endOfDay())->count();
        }

        return array_filter($badges);
    }
}
