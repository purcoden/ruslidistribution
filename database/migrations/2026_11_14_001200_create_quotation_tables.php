<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('service_type', 20);
            $table->string('origin', 120);
            $table->string('destination', 120);
            $table->string('cargo', 255);
            $table->string('volume', 120)->nullable();
            $table->date('ready_on')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 10)->default('open');
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('answered_at')->nullable();
            $table->char('currency', 3)->default('IDR');
            $table->unsignedBigInteger('answer_cost')->nullable();
            $table->text('answer_notes')->nullable();
            $table->date('valid_until')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'requested_by']);
        });

        Schema::create('quotation_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('period', 6);
            $table->unsignedInteger('last')->default(0);

            $table->unique(['company_id', 'period']);
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('rate_inquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('number', 40);
            $table->foreignId('parent_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->unsignedSmallInteger('revision_no')->default(0);
            $table->string('title');
            $table->string('status', 20)->default('draft');
            $table->char('currency', 3)->default('IDR');
            $table->decimal('exchange_rate', 16, 4)->default(1);
            $table->date('valid_until');
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('tax')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedBigInteger('cost')->default(0);
            $table->decimal('margin_pct', 6, 2)->default(0);
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->string('approval_note')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'owner_id']);
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description');
            $table->string('unit', 30)->nullable();
            $table->decimal('qty', 12, 2);
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('unit_cost')->default(0);
        });

        Schema::create('quotation_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('title');
            $table->char('currency', 3)->default('IDR');
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->unsignedSmallInteger('validity_days')->default(14);
            $table->text('terms')->nullable();
            $table->json('items');
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_templates');
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('quotation_sequences');
        Schema::dropIfExists('rate_inquiries');
    }
};
