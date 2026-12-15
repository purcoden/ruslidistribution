<?php

namespace App\Modules\Activity\Support;

use App\Models\User;
use App\Notifications\SystemNotification;
use App\Support\CompanyAccess;
use App\Support\Enums\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Sends in-app notifications. Like logging, a failure here must not break the user's action.
 */
final class Notifier
{
    /**
     * Active Administrators of a company.
     *
     * @return Collection<int, User>
     */
    public function administrators(int $companyId): Collection
    {
        $tables = config('permission.table_names');

        return User::query()->where('active', true)
            ->whereIn('id', fn ($q) => $q->select('user_id')->from('company_users')->where('company_id', $companyId)->where('active', true))
            ->whereIn('id', fn ($q) => $q->select('mr.model_id')->from($tables['model_has_roles'].' as mr')
                ->join($tables['roles'].' as r', 'r.id', '=', 'mr.role_id')
                ->where('mr.company_id', $companyId)->where('mr.model_type', (new User)->getMorphClass())->where('r.name', Role::Administrator->value))
            ->get();
    }

    /**
     * Notify a company's Administrators, except the person who did it and the person it is about
     * (who gets their own, more personal notification).
     */
    public function administratorsOf(int $companyId, string $title, string $body, string $kind, ?string $url = null, ?User $subject = null): void
    {
        $skip = array_filter([auth()->id(), $subject?->getKey()]);
        $this->send($this->administrators($companyId)->reject(fn (User $u) => in_array($u->getKey(), $skip, true)), $title, $body, $kind, $url, $companyId);
    }

    /**
     * Notify active members of a company who hold a permission there (except whoever did it).
     */
    public function withPermission(int $companyId, string $permission, string $title, string $body, string $kind, ?string $url = null): void
    {
        $access = app(CompanyAccess::class);
        $users = User::query()->where('active', true)
            ->whereIn('id', fn ($q) => $q->select('user_id')->from('company_users')->where('company_id', $companyId)->where('active', true))
            ->whereKeyNot((int) auth()->id())
            ->get()
            ->filter(fn (User $u) => $access->can($u, $permission, $companyId));

        $this->send($users, $title, $body, $kind, $url, $companyId);
    }

    public function user(User $user, string $title, string $body, string $kind, ?string $url = null, ?int $companyId = null): void
    {
        $this->send(collect([$user]), $title, $body, $kind, $url, $companyId);
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function send(Collection $users, string $title, string $body, string $kind, ?string $url, ?int $companyId): void
    {
        if ($users->isEmpty()) {
            return;
        }

        try {
            Notification::sendNow($users->unique('id'), new SystemNotification($title, $body, $kind, $url, $companyId));
        } catch (\Throwable $e) {
            Log::warning('Could not send notification: '.$e->getMessage());
        }
    }
}
