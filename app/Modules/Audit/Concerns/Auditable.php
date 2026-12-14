<?php

namespace App\Modules\Audit\Concerns;

use App\Modules\Audit\Models\AuditLog;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Mencatat created, updated, dan deleted ke audit_logs.
 *
 * Kolom rahasia tidak pernah dicatat. Model dapat menambah daftarnya lewat
 * properti $auditExclude.
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => $model->writeAudit('created', [], $model->getAttributes()));

        static::updated(function (Model $model): void {
            $changes = $model->getChanges();
            unset($changes['updated_at']);

            if ($changes === []) {
                return;
            }

            $model->writeAudit('updated', array_intersect_key($model->getOriginal(), $changes), $changes);
        });

        static::deleted(fn (Model $model) => $model->writeAudit('deleted', $model->getOriginal(), []));
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }

    /**
     * Perusahaan pemilik catatan audit. Model tanpa company_id mengganti ini.
     */
    protected function auditCompanyId(): ?int
    {
        $id = $this->getAttribute('company_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    protected function writeAudit(string $action, array $old, array $new): void
    {
        $companyId = $this->auditCompanyId();

        if ($companyId === null) {
            return;
        }

        $hidden = array_merge(['password', 'remember_token'], $this->auditExclude ?? []);

        $request = app()->runningInConsole() ? null : request();

        app(CompanyContext::class)->unscoped(function () use ($action, $old, $new, $hidden, $companyId, $request): void {
            (new AuditLog)->forceFill([
                'company_id' => $companyId,
                'user_id' => auth()->id(),
                'action' => $action,
                'auditable_type' => $this->getMorphClass(),
                'auditable_id' => $this->getKey(),
                'old_values' => $old === [] ? null : array_diff_key($old, array_flip($hidden)),
                'new_values' => $new === [] ? null : array_diff_key($new, array_flip($hidden)),
                'ip_address' => $request?->ip(),
            ])->save();
        });
    }
}
