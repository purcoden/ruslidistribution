<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label', 80);
            $table->string('display_phone', 20);
            $table->string('phone_number_id', 40)->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'user_id']);
        });

        Schema::create('suppressions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('channel', 10);
            $table->string('address', 190);
            $table->string('reason', 20);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['company_id', 'channel', 'address']);
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->string('channel', 10);
            $table->string('status', 20)->default('draft');
            $table->json('subject_variants')->nullable();
            $table->text('body')->nullable();
            $table->foreignId('wa_number_id')->nullable()->constrained('wa_numbers')->nullOnDelete();
            $table->string('wa_template', 120)->nullable();
            $table->string('wa_language', 10)->nullable();
            $table->json('wa_params')->nullable();
            $table->json('audience')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->string('approval_note')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address', 190);
            $table->string('name');
            $table->string('status', 10)->default('pending');
            $table->unsignedTinyInteger('subject_idx')->default(0);
            $table->string('token', 40)->unique();
            $table->string('provider_message_id', 190)->nullable()->index();
            $table->string('error')->nullable();
            $table->dateTime('queued_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->dateTime('replied_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'address']);
            $table->index(['campaign_id', 'status']);
            $table->index(['company_id', 'address']);
        });

        Schema::create('wa_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('wa_number_id')->constrained('wa_numbers')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_e164', 20);
            $table->text('body');
            $table->string('wa_message_id', 190)->unique();
            $table->dateTime('received_at');
            $table->dateTime('handled_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'handled_at', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_messages');
        Schema::dropIfExists('campaign_recipients');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('suppressions');
        Schema::dropIfExists('wa_numbers');
    }
};
