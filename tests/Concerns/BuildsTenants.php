<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\Role;
use Database\Seeders\CompanySeeder;
use Database\Seeders\RolePermissionSeeder;

trait BuildsTenants
{
    /**
     * Isi tiga perusahaan, cabang, dan role bawaan.
     */
    protected function seedTenants(): void
    {
        $this->seed([CompanySeeder::class, RolePermissionSeeder::class]);
    }

    protected function company(string $code): Company
    {
        return Company::query()->where('code', $code)->firstOrFail();
    }

    /**
     * Buat pengguna dengan role berbeda di tiap perusahaan.
     *
     * @param  array<string, Role|array{0: Role, 1: string}>  $roles  kode perusahaan => role, atau [role, kode cabang]
     * @param  array<string, mixed>  $attributes
     */
    protected function userWith(array $roles, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);

        foreach ($roles as $code => $spec) {
            [$role, $branchCode] = is_array($spec) ? $spec : [$spec, null];

            $this->company($code)->addMember($user, $role, $branchCode ? $this->branchOf($code, $branchCode) : null);
        }

        return $user->refresh();
    }

    /**
     * Jalankan callback dalam konteks perusahaan tertentu.
     *
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    protected function inCompany(string $code, \Closure $callback): mixed
    {
        return $this->context()->using($this->company($code), $callback);
    }

    protected function branchOf(string $code, string $branchCode): Branch
    {
        return $this->context()->using(
            $this->company($code),
            fn () => Branch::query()->where('code', $branchCode)->firstOrFail(),
        );
    }
}
