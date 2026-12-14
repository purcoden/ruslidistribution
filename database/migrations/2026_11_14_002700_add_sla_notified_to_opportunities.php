<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->dateTime('lead_sla_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('opportunities', fn (Blueprint $table) => $table->dropColumn('lead_sla_notified_at'));
    }
};
