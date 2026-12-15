<?php

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->decimal('po_approval_limit', 12, 2)->default(5000)->after('adjustment_approval_limit');
        });

        // Exchange rates are stored as foreign currency per 1 AUD (AUD/USD 0.6500 = 0.65).
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->char('currency', 3)->default('AUD');
            $table->decimal('exchange_rate', 12, 6)->default(1);
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->string('status', 20)->default('draft');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->text('note')->nullable();
            $table->unsignedSmallInteger('revision')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->string('sent_to')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
            $table->index(['supplier_id', 'status']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('product_units')->nullOnDelete();
            $table->string('unit_name', 40);
            $table->unsignedInteger('unit_factor')->default(1);
            $table->decimal('quantity', 14, 3);
            $table->decimal('price', 14, 4);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->foreignId('tax_code_id')->nullable()->constrained('tax_codes')->nullOnDelete();
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->decimal('tax_amount', 14, 2);
            $table->decimal('quantity_received', 14, 3)->default(0);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->decimal('exchange_rate', 12, 6)->default(1);
            $table->string('delivery_note', 60)->nullable();
            $table->string('supplier_invoice', 60)->nullable();
            $table->string('photo_path')->nullable();
            $table->text('note')->nullable();
            $table->text('damage_note')->nullable();
            $table->decimal('total_value', 14, 2)->default(0);
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->nullOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('base_quantity', 14, 3);
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('value', 14, 2);
            $table->decimal('landed_cost', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('landed_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->string('method', 10)->default('value');
            $table->decimal('total_aud', 14, 2)->default(0);
            $table->decimal('import_gst', 14, 2)->default(0);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
        });

        Schema::create('landed_cost_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landed_cost_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);
            $table->string('description', 120)->nullable();
            $table->char('currency', 3)->default('AUD');
            $table->decimal('exchange_rate', 12, 6)->default(1);
            $table->decimal('amount', 14, 2);
            $table->decimal('amount_aud', 14, 2);
        });

        // How each landed cost was shared out. "unapplied" is the part that belongs to stock already sold.
        Schema::create('landed_cost_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landed_cost_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goods_receipt_line_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('basis', 16, 4);
            $table->decimal('amount', 14, 2);
            $table->decimal('applied', 14, 2);
            $table->decimal('unapplied', 14, 2);
        });

        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('reason', 20);
            $table->text('note')->nullable();
            $table->decimal('total_value', 14, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
        });

        Schema::create('supplier_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->nullOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 4)->nullable();
            $table->decimal('value', 14, 2)->nullable();
        });

        // The supplier's own code and the last price paid, per SKU. Filled from approved purchase orders.
        Schema::create('supplier_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->string('supplier_sku', 64)->nullable();
            $table->decimal('last_price', 14, 4)->nullable();
            $table->char('last_currency', 3)->nullable();
            $table->foreignId('last_unit_id')->nullable()->constrained('product_units')->nullOnDelete();
            $table->date('last_ordered_at')->nullable();
            $table->timestamps();

            $table->unique(['supplier_id', 'variant_id']);
            $table->index(['variant_id', 'last_ordered_at']);
        });

        app()->call([new RolePermissionSeeder, 'run']);
    }

    public function down(): void
    {
        foreach (['supplier_variants', 'supplier_return_lines', 'supplier_returns', 'landed_cost_allocations', 'landed_cost_lines', 'landed_costs',
            'goods_receipt_lines', 'goods_receipts', 'purchase_order_lines', 'purchase_orders'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('po_approval_limit'));
    }
};
