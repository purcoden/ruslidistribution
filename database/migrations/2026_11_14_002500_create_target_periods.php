<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('target_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->date('month');
            $table->string('status', 12)->default('draft');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'month']);
        });

        // Izin baru targets.approve untuk Admin Group dan Manager di setiap perusahaan yang sudah ada.
        $permissions = config('permission.table_names.permissions');
        $roles = config('permission.table_names.roles');
        $pivot = config('permission.table_names.role_has_permissions');

        $id = DB::table($permissions)->where('name', 'targets.approve')->where('guard_name', 'web')->value('id')
            ?? DB::table($permissions)->insertGetId(['name' => 'targets.approve', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

        foreach (DB::table($roles)->whereIn('name', ['admin_group', 'manager'])->pluck('id') as $roleId) {
            DB::table($pivot)->insertOrIgnore(['permission_id' => $id, 'role_id' => $roleId]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('target_periods');
    }
};
