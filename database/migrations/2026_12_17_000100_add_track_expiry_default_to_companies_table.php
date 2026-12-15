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
            $table->boolean('track_expiry_default')->default(false)->after('prices_include_gst');
        });

        // Food and groceries carry use-by and best-before dates; furniture doesn't.
        DB::table('companies')->whereIn('code', ['FOOD', 'SHOP'])->update(['track_expiry_default' => true]);
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('track_expiry_default');
        });
    }
};
