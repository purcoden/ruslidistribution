<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\Role;
use Database\Seeders\CompanySeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Role as RoleModel;

trait BuildsTenants
{
    /**
     * Seed the companies (SHOP, FOOD, FURN) and built-in roles.
     */
    protected function seedTenants(): void
    {
        $this->seed([CompanySeeder::class, LocationSeeder::class, RolePermissionSeeder::class]);
    }

    protected function company(string $code): Company
    {
        return Company::query()->where('code', $code)->firstOrFail();
    }

    /**
     * Create a user with a (possibly different) role in each company.
     *
     * @param  array<string, Role|string>  $roles  company code => role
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
     * A custom role in the given company with the given permissions.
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
     * Run the callback in the given company's context.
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
