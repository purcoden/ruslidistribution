<?php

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
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->string('channel', 8)->default('staff');
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 16)->index();
            $table->date('order_date');
            $table->date('delivery_date')->nullable();
            $table->string('delivery_address', 300)->nullable();
            $table->string('delivery_instructions', 300)->nullable();
            $table->foreignId('payment_term_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payment_term_name', 40)->nullable();
            $table->string('customer_reference', 60)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('gst', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->string('approval_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'customer_id']);
        });

        Schema::create('sales_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('product_units')->nullOnDelete();
            $table->string('sku', 40);
            $table->string('description', 200);
            $table->string('unit_name', 40);
            $table->unsignedInteger('unit_factor')->default(1);
            $table->decimal('quantity', 12, 3);
            $table->decimal('quantity_base', 14, 3);
            $table->decimal('shipped_base', 14, 3)->default(0);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('list_price', 12, 2);
            $table->string('price_source', 12);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('net', 15, 2);
            $table->decimal('gst', 15, 2);
            $table->decimal('total', 15, 2);
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index('variant_id');
        });

        app()->call([new RolePermissionSeeder, 'run']);

        // Warehouse staff pick and dispatch what Sales takes.
        foreach (DB::table('roles')->where('name', 'warehouse')->get() as $role) {
            $ids = DB::table('permissions')->whereIn('name', ['orders.view', 'deliveries.view', 'deliveries.create'])->pluck('id');
            foreach ($ids as $id) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $role->id]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_lines');
        Schema::dropIfExists('sales_orders');
    }
};
