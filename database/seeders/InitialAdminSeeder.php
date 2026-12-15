<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Initial administrator account from SEED_ADMIN_* in .env, added to every company.
 */
class InitialAdminSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('crm.seed_admin');

        if (blank($config['email'])) {
            $this->command?->warn('SEED_ADMIN_EMAIL is empty: administrator account not created.');

            return;
        }

        $email = Str::lower($config['email']);

        if (User::query()->where('email', $email)->exists()) {
            $this->command?->info("Account {$email} already exists, skipped.");

            return;
        }

        $password = filled($config['password']) ? $config['password'] : Str::password(20, symbols: false);

        $user = User::query()->create([
            'name' => $config['name'],
            'email' => $email,
            'password' => $password,
            'active' => true,
        ]);

        foreach (Company::query()->get() as $company) {
            $company->addMember($user, Role::Administrator);
        }

        $this->command?->info("Administrator account created: {$email}");

        if (blank($config['password'])) {
            $this->command?->warn("Random password (shown once, save it now): {$password}");
        }
    }
}
