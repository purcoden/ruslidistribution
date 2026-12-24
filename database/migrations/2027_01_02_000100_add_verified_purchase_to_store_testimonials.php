<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reviews are written about a product. verified_purchase marks one whose author had an order with that product when
 * they wrote it, shown as "Verified buyer".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_testimonials', function (Blueprint $table) {
            $table->boolean('verified_purchase')->default(false)->after('published');
            $table->index(['company_id', 'product_id', 'published']);
        });
    }

    public function down(): void
    {
        Schema::table('store_testimonials', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'product_id', 'published']);
            $table->dropColumn('verified_purchase');
        });
    }
};
