<?php

namespace App\Support\Concerns;

use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;
use App\Support\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Menandai model sebagai milik satu perusahaan.
 *
 * - Kueri otomatis disaring ke perusahaan aktif.
 * - Saat dibuat, company_id diisi dari perusahaan aktif.
 * - Menulis ke perusahaan lain, atau memindahkan baris antar perusahaan, ditolak.
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Model $model): void {
            $context = app(CompanyContext::class);

            if ($context->isUnscoped()) {
                if ($model->getAttribute('company_id') === null) {
                    throw new LogicException(sprintf('%s harus punya company_id eksplisit di luar konteks perusahaan.', $model::class));
                }

                return;
            }

            $activeId = $context->id();

            if ($activeId === null) {
                throw new LogicException(sprintf('Tidak ada perusahaan aktif saat membuat %s.', $model::class));
            }

            if ($model->getAttribute('company_id') === null) {
                $model->setAttribute('company_id', $activeId);
            } elseif ((int) $model->getAttribute('company_id') !== $activeId) {
                throw new LogicException(sprintf('%s tidak boleh dibuat untuk perusahaan lain.', $model::class));
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('company_id')) {
                throw new LogicException(sprintf('company_id pada %s tidak boleh diubah.', $model::class));
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withoutGlobalScopes();
    }
}
