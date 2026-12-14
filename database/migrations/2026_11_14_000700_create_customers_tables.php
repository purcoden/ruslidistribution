<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entity_type', 12)->default('company');
            $table->string('name');
            $table->string('name_key')->index();
            $table->string('npwp', 20)->nullable();
            $table->string('industry', 80)->nullable();
            $table->string('tier', 1)->nullable();
            $table->string('city', 80)->nullable();
            $table->text('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->json('transport_modes')->nullable();
            $table->json('main_ports')->nullable();
            $table->json('commodities')->nullable();
            $table->string('status', 12)->default('prospect');
            $table->date('contract_ends_on')->nullable();
            $table->date('last_order_on')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'npwp']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'owner_id']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('job_title', 80)->nullable();
            $table->string('phone_e164', 20)->nullable();
            $table->string('whatsapp_e164', 20)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('active')->default(true);
            $table->string('consent_source', 60)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'phone_e164']);
            $table->index(['company_id', 'whatsapp_e164']);
            $table->index(['company_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('customers');
    }
};
