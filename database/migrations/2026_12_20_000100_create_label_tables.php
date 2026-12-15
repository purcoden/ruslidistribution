<?php

use App\Support\Enums\Role as BuiltinRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('kind', 12);
            $table->string('paper', 6)->default('sheet');
            $table->decimal('page_width', 6, 2);
            $table->decimal('page_height', 6, 2);
            $table->unsignedTinyInteger('columns')->default(1);
            $table->unsignedTinyInteger('rows')->default(1);
            $table->decimal('label_width', 6, 2);
            $table->decimal('label_height', 6, 2);
            $table->decimal('margin_top', 5, 2)->default(0);
            $table->decimal('margin_left', 5, 2)->default(0);
            $table->decimal('gap_x', 5, 2)->default(0);
            $table->decimal('gap_y', 5, 2)->default(0);
            $table->boolean('show_price')->default(false);
            $table->boolean('show_unit_price')->default(false);
            $table->boolean('show_batch')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'kind']);
        });

        Schema::create('label_reprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->decimal('old_price', 12, 2);
            $table->decimal('new_price', 12, 2);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'printed_at']);
        });

        app()->call([new RolePermissionSeeder, 'run']);

        // Labels is a new module: existing Warehouse roles get printing, as a new company's Warehouse role does.
        $tables = config('permission.table_names');
        $permission = DB::table($tables['permissions'])->where('name', 'labels.view')->value('id');
        foreach (DB::table($tables['roles'])->where('name', BuiltinRole::Warehouse->value)->pluck('id') as $roleId) {
            DB::table($tables['role_has_permissions'])->insertOrIgnore(['permission_id' => $permission, 'role_id' => $roleId]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('label_reprints');
        Schema::dropIfExists('label_templates');
    }
};
