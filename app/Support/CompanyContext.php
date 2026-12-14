<?php

namespace App\Support;

use App\Modules\Organization\Models\Company;
use Closure;
use Spatie\Permission\PermissionRegistrar;

/**
 * The current company for this request or job.
 *
 * Roles and permissions (spatie/laravel-permission, teams mode) are resolved against this context.
 * Registered as a scoped binding, so it's safe under Octane and queue workers.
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
        abort_if($this->companyId === null, 403, 'No company selected.');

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
     * Run the callback as the given company, then restore the previous context.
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
