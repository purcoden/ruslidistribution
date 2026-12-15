<?php

use Database\Seeders\LocationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 3: locations & bins, stock per company × location × SKU (plus batches), an append-only movement
 * ledger, transfers, adjustments, stock counts and gap-free document numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('document_prefix', 10)->nullable()->after('track_expiry_default');
            $table->decimal('adjustment_approval_limit', 12, 2)->default(0)->after('document_prefix');
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->unique(['company_id', 'type', 'year']);
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('type', 20)->default('warehouse');
            $table->string('address', 190)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('company_location', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->primary(['company_id', 'location_id']);
        });

        Schema::create('bins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['location_id', 'code']);
        });

        // Per SKU per location: default bin and minimum stock.
        Schema::create('variant_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bin_id')->nullable()->constrained('bins')->nullOnDelete();
            $table->decimal('min_quantity', 14, 3)->nullable();
            $table->timestamps();
            $table->unique(['variant_id', 'location_id']);
        });

        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->string('batch_number', 40);
            $table->date('expiry_date')->nullable()->index();
            $table->timestamps();
            $table->unique(['variant_id', 'batch_number']);
        });

        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('quantity', 14, 3)->default(0);
            $table->timestamps();
            $table->unique(['location_id', 'variant_id']);
            $table->index(['company_id', 'location_id']);
        });

        Schema::create('batch_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('stock_batches')->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3)->default(0);
            $table->timestamps();
            $table->unique(['batch_id', 'location_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 12, 4);
            $table->decimal('value', 14, 2);
            $table->decimal('balance_after', 14, 3);
            $table->nullableMorphs('document');
            $table->string('document_number', 40)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['variant_id', 'location_id', 'id']);
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('number', 40);
            $table->foreignId('from_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('to_location_id')->constrained('locations')->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->index(['status', 'to_location_id']);
        });

        Schema::create('stock_transfer_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('quantity_received', 14, 3)->nullable();
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->string('note', 255)->nullable();
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('number', 40);
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('reason', 20);
            $table->string('status', 20)->default('pending');
            $table->text('note')->nullable();
            $table->decimal('total_value', 14, 2)->default(0);
            $table->foreignId('stock_count_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('stock_adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adjustment_id')->constrained('stock_adjustments')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 12, 4)->default(0);
            $table->decimal('value', 14, 2)->default(0);
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('number', 40);
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->boolean('opening')->default(false);
            $table->string('status', 20)->default('counting');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('adjustment_id')->nullable()->constrained('stock_adjustments')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('count_id')->constrained('stock_counts')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->restrictOnDelete();
            $table->decimal('system_quantity', 14, 3);
            $table->decimal('counted_quantity', 14, 3);
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('counted_at')->nullable();
            $table->index(['count_id', 'variant_id']);
        });

        app()->call([new LocationSeeder, 'run']);
        // New stock permissions, and the built-in Purchasing and Warehouse roles.
        app()->call([new RolePermissionSeeder, 'run']);
    }

    public function down(): void
    {
        foreach (['stock_count_lines', 'stock_counts', 'stock_adjustment_lines', 'stock_adjustments', 'stock_transfer_lines', 'stock_transfers',
            'stock_movements', 'batch_levels', 'stock_levels', 'stock_batches', 'variant_locations', 'bins', 'company_location', 'locations', 'document_sequences'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['document_prefix', 'adjustment_approval_limit']);
        });
    }
};
