<?php

namespace App\Support;

use App\Modules\Organization\Models\Company;
use Closure;
use Spatie\Permission\PermissionRegistrar;

/**
 * Perusahaan yang sedang aktif untuk request atau job ini.
 *
 * Semua model yang memakai BelongsToCompany disaring lewat konteks ini. Bila tidak
 * ada konteks, kueri mengembalikan nol baris dan penulisan ditolak (gagal tertutup).
 * Konteks didaftarkan sebagai scoped binding, sehingga aman untuk Octane dan queue worker.
 */
final class CompanyContext
{
    private ?int $companyId = null;

    private bool $unscoped = false;

    public function id(): ?int
    {
        return $this->companyId;
    }

    /**
     * Perusahaan aktif sebagai model (untuk kop dokumen, prefix nomor, batas margin).
     */
    public function current(): Company
    {
        abort_if($this->companyId === null, 403, 'Tidak ada perusahaan aktif.');

        return Company::query()->findOrFail($this->companyId);
    }

    public function isUnscoped(): bool
    {
        return $this->unscoped;
    }

    public function set(Company|int|null $company): void
    {
        $this->companyId = $company instanceof Company ? $company->getKey() : $company;
        $this->syncPermissionTeam();
    }

    public function clear(): void
    {
        $this->companyId = null;
        $this->unscoped = false;
        $this->syncPermissionTeam();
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
        [$previousId, $previousUnscoped] = [$this->companyId, $this->unscoped];

        $this->unscoped = false;
        $this->set($company);

        try {
            return $callback();
        } finally {
            $this->unscoped = $previousUnscoped;
            $this->set($previousId);
        }
    }

    /**
     * Jalankan callback tanpa penyaringan perusahaan. Hanya untuk seeder, perintah artisan,
     * dan laporan level Group yang sudah diperiksa hak aksesnya.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function unscoped(Closure $callback): mixed
    {
        $previous = $this->unscoped;
        $this->unscoped = true;

        try {
            return $callback();
        } finally {
            $this->unscoped = $previous;
        }
    }

    private function syncPermissionTeam(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->companyId);
    }
}
