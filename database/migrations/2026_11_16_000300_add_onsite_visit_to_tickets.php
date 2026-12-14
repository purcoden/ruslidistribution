<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Penugasan kunjungan ke cabang: cabang tujuan, jadwal, dan checkpoint tiba (dengan lokasi). */
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->boolean('onsite')->default(false)->after('contact_phone');
            $table->foreignId('visit_branch_id')->nullable()->after('onsite')->constrained('branches')->nullOnDelete();
            $table->dateTime('visit_at')->nullable()->after('visit_branch_id');
            $table->dateTime('arrived_at')->nullable()->after('started_at');
            $table->decimal('arrived_lat', 10, 7)->nullable()->after('arrived_at');
            $table->decimal('arrived_lng', 10, 7)->nullable()->after('arrived_lat');
            $table->unsignedSmallInteger('arrived_accuracy_m')->nullable()->after('arrived_lng');

            $table->index(['company_id', 'onsite']);
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'onsite']);
            $table->dropConstrainedForeignId('visit_branch_id');
            $table->dropColumn(['onsite', 'visit_at', 'arrived_at', 'arrived_lat', 'arrived_lng', 'arrived_accuracy_m']);
        });
    }
};
