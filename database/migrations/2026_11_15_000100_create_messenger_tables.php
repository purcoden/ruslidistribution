<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messenger_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('messenger_tasks')->nullOnDelete();
            $table->string('number', 30)->nullable()->index();
            $table->string('title');
            $table->string('kind', 12)->default('document');
            $table->string('priority', 8)->default('normal');
            $table->string('status', 12)->default('requested');
            $table->text('notes')->nullable();
            $table->json('proof')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->dateTime('assigned_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->decimal('return_lat', 10, 7)->nullable();
            $table->decimal('return_lng', 10, 7)->nullable();
            $table->unsignedSmallInteger('return_accuracy_m')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['assignee_id', 'status']);
            $table->index(['company_id', 'due_at']);
        });

        Schema::create('messenger_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('task_id')->constrained('messenger_tasks')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('seq');
            $table->string('name');
            $table->string('address', 500)->nullable();
            $table->string('pic_name', 120)->nullable();
            $table->string('pic_phone', 30)->nullable();
            $table->text('items')->nullable();
            $table->string('status', 10)->default('pending');
            $table->dateTime('arrived_at')->nullable();
            $table->decimal('arrived_lat', 10, 7)->nullable();
            $table->decimal('arrived_lng', 10, 7)->nullable();
            $table->unsignedSmallInteger('arrived_accuracy_m')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->decimal('finished_lat', 10, 7)->nullable();
            $table->decimal('finished_lng', 10, 7)->nullable();
            $table->unsignedSmallInteger('finished_accuracy_m')->nullable();
            $table->string('receiver_name', 120)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('fail_reason', 255)->nullable();
            $table->string('note', 500)->nullable();
            $table->boolean('proof_incomplete')->default(false);
            $table->timestamps();

            $table->index(['task_id', 'seq']);
        });

        Schema::create('messenger_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('task_id')->constrained('messenger_tasks')->cascadeOnDelete();
            $table->foreignId('stop_id')->nullable()->constrained('messenger_stops')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('uuid', 40)->unique();
            $table->string('type', 10);
            $table->dateTime('occurred_at');
            $table->dateTime('synced_at');
            $table->boolean('offline')->default(false);
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedSmallInteger('accuracy_m')->nullable();
            $table->timestamps();

            $table->index(['task_id', 'type']);
        });

        Schema::create('messenger_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('period', 6);
            $table->unsignedInteger('last')->default(0);
            $table->unique(['company_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messenger_sequences');
        Schema::dropIfExists('messenger_events');
        Schema::dropIfExists('messenger_stops');
        Schema::dropIfExists('messenger_tasks');
    }
};
