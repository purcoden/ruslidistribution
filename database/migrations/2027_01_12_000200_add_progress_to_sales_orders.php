<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dateTime('making_at')->nullable()->after('decision_note');
            $table->dateTime('ready_at')->nullable()->after('making_at');
        });

        // What happens between preparing and ready: goods are packed, or food is cooked.
        Schema::table('companies', function (Blueprint $table) {
            $table->string('order_making', 20)->default('packing');
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', fn (Blueprint $table) => $table->dropColumn(['making_at', 'ready_at']));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('order_making'));
    }
};
