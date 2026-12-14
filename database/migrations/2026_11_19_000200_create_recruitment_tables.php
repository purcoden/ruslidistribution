<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pengaturan rekrutmen per perusahaan: masa simpan data, teks persetujuan, template pesan.
        Schema::create('recruitment_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('retention_months')->nullable()->default(12);
            $table->string('default_mode', 10)->default('rules');
            $table->text('consent_text')->nullable();
            $table->text('reject_template')->nullable();
            $table->text('invite_template')->nullable();
            $table->timestamps();
        });

        Schema::create('job_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->json('payload');
            $table->timestamps();
        });

        Schema::create('job_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('slug', 190);
            $table->string('employment_type', 20)->default('tetap');
            $table->string('location', 120)->nullable();
            $table->text('description')->nullable();
            $table->text('requirements')->nullable();
            $table->string('status', 10)->default('draft');
            $table->date('closes_on')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('screening_mode', 10)->default('rules');
            $table->boolean('auto_reject_knockout')->default(false);
            $table->boolean('cv_required')->default(true);
            $table->json('questions')->nullable();
            $table->json('must_have')->nullable();
            $table->json('nice_to_have')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'slug']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('email', 190)->nullable();
            $table->string('email_key', 190)->nullable();
            $table->string('phone_e164', 20)->nullable();
            $table->string('cv_path')->nullable();
            $table->string('cv_original_name', 190)->nullable();
            $table->string('cv_mime', 100)->nullable();
            $table->unsignedInteger('cv_size')->nullable();
            $table->string('cv_hash', 64)->nullable()->index();
            $table->longText('cv_text')->nullable();
            $table->boolean('cv_unreadable')->default(false);
            $table->timestamp('consent_at')->nullable();
            $table->timestamp('erased_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'email_key']);
            $table->index(['company_id', 'phone_e164']);
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_id')->constrained('job_postings')->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 15)->default('applied');
            $table->string('source', 20)->default('web');
            $table->json('answers')->nullable();
            $table->boolean('knockout_failed')->default(false);
            $table->json('knockout_reasons')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->json('score_breakdown')->nullable();
            $table->text('ai_summary')->nullable();
            $table->text('notes')->nullable();
            $table->string('decision', 10)->nullable();
            $table->date('decision_on')->nullable();
            $table->text('decision_note')->nullable();
            $table->string('decision_file_path')->nullable();
            $table->foreignId('decision_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->useCurrent();
            $table->timestamp('stage_changed_at')->nullable();
            $table->timestamps();

            $table->unique(['job_id', 'candidate_id']);
            $table->index(['company_id', 'stage']);
        });

        Schema::create('application_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['application_events', 'applications', 'candidates', 'job_postings', 'job_templates', 'recruitment_settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
