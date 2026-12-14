<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lampiran tiket/komentar (foto, screenshot, PDF) dan hitungan buka kembali. */
    public function up(): void
    {
        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('ticket_events')->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name', 150);
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->timestamps();

            $table->index(['ticket_id', 'event_id']);
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->unsignedSmallInteger('reopen_count')->default(0)->after('block_count');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('reopen_count');
        });
        Schema::dropIfExists('ticket_attachments');
    }
};
