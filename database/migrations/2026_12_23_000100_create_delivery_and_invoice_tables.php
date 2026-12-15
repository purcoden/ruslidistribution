<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('status', 12)->default('dispatched');
            $table->string('delivery_address', 300)->nullable();
            $table->string('notes', 300)->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at');
            $table->string('received_by', 80)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
        });

        Schema::create('delivery_note_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_line_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('sku', 40);
            $table->string('description', 200);
            $table->string('unit_name', 40);
            $table->unsignedInteger('unit_factor')->default(1);
            $table->decimal('quantity', 12, 3);
            $table->decimal('quantity_base', 14, 3);
            $table->decimal('unit_cost', 12, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->string('type', 12)->default('invoice');
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('delivery_note_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->string('channel', 8)->default('staff');
            $table->date('invoice_date');
            $table->date('due_date');
            $table->string('payment_term_name', 40)->nullable();
            $table->string('customer_name', 160)->nullable();
            $table->string('customer_abn', 20)->nullable();
            $table->string('delivery_address', 300)->nullable();
            $table->string('customer_reference', 60)->nullable();
            $table->string('notes', 500)->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('gst', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('amount_paid', 15, 2)->default(0);
            $table->decimal('amount_credited', 15, 2)->default(0);
            $table->string('status', 10)->default('issued');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'customer_id', 'status']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->string('sku', 40);
            $table->string('description', 200);
            $table->string('unit_name', 40);
            $table->unsignedInteger('unit_factor')->default(1);
            $table->decimal('quantity', 12, 3);
            $table->decimal('quantity_base', 14, 3);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('net', 15, 2);
            $table->decimal('gst', 15, 2);
            $table->decimal('total', 15, 2);
            $table->decimal('unit_cost', 12, 4)->default(0);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('delivery_note_lines');
        Schema::dropIfExists('delivery_notes');
    }
};
