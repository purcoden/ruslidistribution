<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('clarification_note', 500)->nullable();
            $table->foreignId('clarification_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('clarification_at')->nullable();
            $table->string('clarification_reply', 1000)->nullable();
            $table->dateTime('clarification_replied_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('clarification_by');
            $table->dropColumn(['clarification_note', 'clarification_at', 'clarification_reply', 'clarification_replied_at']);
        });
    }
};
