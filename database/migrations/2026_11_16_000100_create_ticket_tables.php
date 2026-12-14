<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('number', 30)->nullable()->index();
            $table->string('title');
            $table->string('category', 12)->default('other');
            $table->string('priority', 8)->default('normal');
            $table->string('status', 12)->default('open');
            $table->text('description')->nullable();
            $table->string('location', 150)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->dateTime('assigned_at')->nullable();
            $table->dateTime('started_at')->nullable();          // pertama kali dikerjakan
            $table->dateTime('work_started_at')->nullable();     // awal segmen kerja yang sedang berjalan
            $table->unsignedInteger('work_seconds')->default(0); // durasi kerja terkumpul (tanpa waktu terkendala)
            $table->dateTime('blocked_at')->nullable();          // awal kendala yang sedang berjalan
            $table->unsignedInteger('blocked_seconds')->default(0);
            $table->unsignedSmallInteger('block_count')->default(0);
            $table->dateTime('resolved_at')->nullable();
            $table->text('resolution')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['assignee_id', 'status']);
            $table->index(['requester_id', 'status']);
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);
            $table->text('note')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->index(['ticket_id', 'occurred_at']);
        });

        Schema::create('ticket_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('period', 6);
            $table->unsignedInteger('last')->default(0);
            $table->unique(['company_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_sequences');
        Schema::dropIfExists('ticket_events');
        Schema::dropIfExists('tickets');
    }
};
