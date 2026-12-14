<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_messages', function (Blueprint $table) {
            $table->string('direction', 3)->default('in')->after('wa_number_id');
            $table->foreignId('sent_by')->nullable()->after('direction')->constrained('users')->nullOnDelete();
            $table->index(['wa_number_id', 'from_e164', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::table('wa_messages', function (Blueprint $table) {
            $table->dropIndex(['wa_number_id', 'from_e164', 'received_at']);
            $table->dropConstrainedForeignId('sent_by');
            $table->dropColumn('direction');
        });
    }
};
