<?php

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * New modules (products, suppliers, customers): create their permissions and give them to Administrator,
     * so an existing install needs no separate seeding step. Re-running is harmless.
     */
    public function up(): void
    {
        app()->call([new RolePermissionSeeder, 'run']);
    }

    public function down(): void
    {
        // Permissions stay; removing them would strip access granted on the Roles screen.
    }
};
