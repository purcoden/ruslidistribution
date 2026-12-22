<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the ANA Food web store and its cashier screen need: product details for the shop, quantity price
 * breaks, promo codes, delivery fees, how an order is paid and delivered, wishlists and customer password resets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('origin', 80)->nullable()->after('description');
            $table->text('ingredients')->nullable()->after('origin');
            $table->string('allergens', 160)->nullable()->after('ingredients');
            $table->boolean('featured')->default(false)->after('active');
            $table->boolean('web_visible')->default(true)->after('featured');
        });

        // Lower price per unit from a quantity (5+ cartons). Level discounts and customer prices still apply on top.
        Schema::create('price_breaks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('product_units')->cascadeOnDelete();
            $table->decimal('min_quantity', 12, 3);
            $table->decimal('price', 12, 2);
            $table->timestamps();

            $table->unique(['variant_id', 'unit_id', 'min_quantity']);
        });

        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('description', 120)->nullable();
            $table->decimal('percent', 5, 2);
            $table->decimal('min_subtotal', 12, 2)->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->decimal('delivery_fee', 10, 2)->nullable();
            $table->decimal('free_delivery_over', 12, 2)->nullable();
            $table->decimal('pos_max_discount', 5, 2)->default(10);
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->string('delivery_method', 10)->default('delivery')->after('delivery_instructions');
            $table->string('payment_method', 14)->nullable()->after('payment_term_name');
            $table->string('promo_code', 30)->nullable()->after('payment_method');
            $table->decimal('discount_percent', 5, 2)->default(0)->after('promo_code');
            $table->decimal('delivery_fee', 10, 2)->default(0)->after('discount_percent');
            $table->decimal('delivery_gst', 10, 2)->default(0)->after('delivery_fee');
        });

        Schema::create('customer_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['customer_account_id', 'variant_id']);
        });

        Schema::table('customer_accounts', function (Blueprint $table) {
            $table->string('city', 80)->nullable()->after('email');
        });

        Schema::create('customer_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_password_reset_tokens');
        Schema::table('customer_accounts', fn (Blueprint $table) => $table->dropColumn('city'));
        Schema::dropIfExists('customer_favorites');
        Schema::table('sales_orders', fn (Blueprint $table) => $table->dropColumn(['delivery_method', 'payment_method', 'promo_code', 'discount_percent', 'delivery_fee', 'delivery_gst']));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['delivery_fee', 'free_delivery_over', 'pos_max_discount']));
        Schema::dropIfExists('promo_codes');
        Schema::dropIfExists('price_breaks');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['origin', 'ingredients', 'allergens', 'featured', 'web_visible']));
    }
};
