<?php

namespace App\Support;

use App\Modules\Organization\Models\Company;
use Closure;
use Spatie\Permission\PermissionRegistrar;

/**
 * Perusahaan yang sedang aktif untuk request atau job ini.
 *
 * Role dan izin (spatie/laravel-permission, mode teams) dibaca menurut konteks ini.
 * Didaftarkan sebagai scoped binding, sehingga aman untuk Octane dan queue worker.
 */
final class CompanyContext
{
    private ?int $companyId = null;

    public function id(): ?int
    {
        return $this->companyId;
    }

    public function current(): Company
    {
        abort_if($this->companyId === null, 403, 'Tidak ada perusahaan aktif.');

        return Company::query()->findOrFail($this->companyId);
    }

    public function set(Company|int|null $company): void
    {
        $this->companyId = $company instanceof Company ? $company->getKey() : $company;
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->companyId);
    }

    public function clear(): void
    {
        $this->set(null);
    }

    /**
     * Jalankan callback dengan perusahaan tertentu, lalu kembalikan konteks sebelumnya.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function using(Company|int $company, Closure $callback): mixed
    {
        $previous = $this->companyId;
        $this->set($company);

        try {
            return $callback();
        } finally {
            $this->set($previous);
        }
    }
}
