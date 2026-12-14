<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class InitialAdminSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('crm.seed_admin');

        if (blank($config['email'])) {
            $this->command?->warn('SEED_ADMIN_EMAIL kosong: akun admin awal tidak dibuat.');

            return;
        }

        $email = Str::lower($config['email']);

        if (User::query()->where('email', $email)->exists()) {
            $this->command?->info("Akun {$email} sudah ada, dilewati.");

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
            $company->addMember($user, Role::AdminGroup);
        }

        $this->command?->info("Akun admin dibuat: {$email}");

        if (blank($config['password'])) {
            $this->command?->warn("Kata sandi acak (tampil sekali, simpan sekarang): {$password}");
        }
    }
}
