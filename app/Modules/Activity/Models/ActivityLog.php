<?php

namespace App\Modules\Activity\Models;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\ActivityEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only history of user actions. The app never edits rows; model:prune removes those
 * older than crm.activity.retention_days.
 */
class ActivityLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Activity log entries are read-only.');
        });
    }

    protected function casts(): array
    {
        return ['properties' => 'array', 'created_at' => 'datetime', 'event' => ActivityEvent::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays((int) config('crm.activity.retention_days')));
    }

    /**
     * Entries visible from a company: its own events, plus company-less events (sign-ins, resets)
     * of its members and of unknown emails.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, int $companyId): void
    {
        $members = User::query()->whereIn('id', fn ($q) => $q->select('user_id')->from('company_users')->where('company_id', $companyId));

        $query->where(fn (Builder $q) => $q->where('company_id', $companyId)->orWhere(fn (Builder $w) => $w->whereNull('company_id')->where(fn (Builder $x) => $x
            ->whereIn('user_id', (clone $members)->select('id'))
            ->orWhereIn('user_email', (clone $members)->select('email'))
            ->orWhereNull('user_id'))));
    }
}
