<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An order can go to several addresses: each order line points at the person and place it is delivered to,
 * and each delivery note serves one of them. Orders without destinations keep their single delivery_address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_order_destinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->string('recipient', 120);
            $table->string('phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('address_line', 190);
            $table->string('suburb', 100);
            $table->string('state', 3);
            $table->char('postcode', 4);
            $table->string('instructions')->nullable();
            $table->decimal('delivery_fee', 10, 2)->default(0);
            $table->decimal('delivery_gst', 10, 2)->default(0);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->foreignId('destination_id')->nullable()->after('sales_order_id')->constrained('sales_order_destinations')->nullOnDelete();
        });

        Schema::table('delivery_notes', function (Blueprint $table) {
            $table->foreignId('destination_id')->nullable()->after('sales_order_id')->constrained('sales_order_destinations')->nullOnDelete();
        });

        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->string('email', 190)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('customer_addresses', fn (Blueprint $table) => $table->dropColumn('email'));
        Schema::table('delivery_notes', fn (Blueprint $table) => $table->dropConstrainedForeignId('destination_id'));
        Schema::table('sales_order_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('destination_id'));
        Schema::dropIfExists('sales_order_destinations');
    }
};
