<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 12)->default('call');
            $table->string('title');
            $table->dateTime('due_at');
            $table->string('priority', 8)->default('medium');
            $table->string('origin', 60)->nullable();
            $table->dateTime('done_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'assignee_id', 'done_at', 'due_at'], 'tasks_agenda_index');
        });

        Schema::create('interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12);
            $table->string('direction', 3)->nullable();
            $table->text('summary');
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->index(['company_id', 'customer_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interactions');
        Schema::dropIfExists('tasks');
    }
};
