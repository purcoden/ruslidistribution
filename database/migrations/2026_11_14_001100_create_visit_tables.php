<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('scheduled_at');
            $table->string('purpose', 255);
            $table->string('status', 12)->default('planned');
            $table->string('approval', 10)->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->string('approval_note')->nullable();
            $table->string('review', 10)->default('none');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->dateTime('checked_in_at')->nullable();
            $table->dateTime('checked_out_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'user_id', 'scheduled_at']);
            $table->index(['company_id', 'status', 'scheduled_at']);
            $table->index(['company_id', 'approval']);
            $table->index(['company_id', 'review']);
        });

        Schema::create('gps_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 3);
            $table->boolean('accepted')->default(true);
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->string('device_id', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->dateTime('client_time')->nullable();
            $table->dateTime('server_time');
            $table->string('photo_path')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'user_id', 'server_time']);
            $table->index(['visit_id', 'kind']);
        });

        Schema::create('visit_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('visit_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('outcome', 20);
            $table->json('services')->nullable();
            $table->text('summary');
            $table->text('obstacles')->nullable();
            $table->boolean('needs_special_rate')->default(false);
            $table->boolean('wants_quotation')->default(false);
            $table->date('next_follow_up_on')->nullable();
            $table->timestamps();
        });

        Schema::create('visit_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->string('rule', 24);
            $table->string('detail');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['visit_id', 'rule']);
        });

        Schema::create('location_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->string('note')->nullable();
            $table->string('status', 10)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_corrections');
        Schema::dropIfExists('visit_flags');
        Schema::dropIfExists('visit_reports');
        Schema::dropIfExists('gps_logs');
        Schema::dropIfExists('visits');
    }
};
