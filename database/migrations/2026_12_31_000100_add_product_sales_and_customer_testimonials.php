<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A product on sale: a percentage off its price between two dates, charged at checkout like any other price.
 * Testimonials can now come from a signed-in shopper, waiting for staff to publish them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('sale_percent', 5, 2)->nullable()->after('web_visible');
            $table->date('sale_starts_on')->nullable()->after('sale_percent');
            $table->date('sale_ends_on')->nullable()->after('sale_starts_on');
        });

        Schema::table('store_testimonials', function (Blueprint $table) {
            $table->foreignId('customer_account_id')->nullable()->after('product_id')->constrained('customer_accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('store_testimonials', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_account_id');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['sale_percent', 'sale_starts_on', 'sale_ends_on']);
        });
    }
};
