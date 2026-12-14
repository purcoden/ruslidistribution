<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\Role;
use Database\Seeders\CompanySeeder;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Role as RoleModel;

trait BuildsTenants
{
    /**
     * Isi perusahaan (SHOP, FOOD, FURN) dan role bawaan.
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
     * @param  array<string, Role|string>  $roles  kode perusahaan => role
     * @param  array<string, mixed>  $attributes
     */
    protected function userWith(array $roles, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);

        foreach ($roles as $code => $role) {
            $this->company($code)->addMember($user, $role);
        }

        return $user->refresh();
    }

    /**
     * Role kustom di perusahaan tertentu dengan izin yang diberikan.
     *
     * @param  list<string>  $permissions
     */
    protected function customRole(string $code, string $label, array $permissions): RoleModel
    {
        return $this->inCompany($code, function () use ($label, $permissions): RoleModel {
            $role = RoleModel::findOrCreate('custom_'.str($label)->slug('_'), 'web');
            $role->forceFill(['label' => $label, 'is_custom' => true])->save();
            $role->syncPermissions($permissions);

            return $role;
        });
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
}
