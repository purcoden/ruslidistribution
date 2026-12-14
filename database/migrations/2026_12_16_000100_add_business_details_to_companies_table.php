<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->char('abn', 11)->nullable()->after('legal_name');
            $table->string('phone', 30)->nullable()->after('abn');
            $table->string('email')->nullable()->after('phone');
            $table->string('address_line')->nullable()->after('email');
            $table->string('suburb', 80)->nullable()->after('address_line');
            $table->string('state', 3)->nullable()->after('suburb');
            $table->char('postcode', 4)->nullable()->after('state');
            $table->boolean('gst_registered')->default(true)->after('postcode');
            $table->boolean('prices_include_gst')->default(true)->after('gst_registered');
        });

        // Trade price lists are usually quoted ex-GST; the shop and showroom price including GST.
        DB::table('companies')->where('code', 'FOOD')->update(['prices_include_gst' => false]);
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['abn', 'phone', 'email', 'address_line', 'suburb', 'state', 'postcode', 'gst_registered', 'prices_include_gst']);
        });
    }
};
