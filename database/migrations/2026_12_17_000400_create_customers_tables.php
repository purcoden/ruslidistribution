<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One customer record for the whole group; each company keeps its own profile and addresses.
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10)->default('individual');
            $table->string('name', 190);
            $table->string('contact_name', 120)->nullable();
            $table->char('abn', 11)->nullable()->index();
            $table->string('email')->nullable()->unique();
            $table->string('phone', 30)->nullable();
            $table->string('phone_digits', 20)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('status', 10)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'customer_id']);
            $table->unique(['company_id', 'code']);
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('label', 40)->nullable();
            $table->string('recipient', 120)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address_line');
            $table->string('suburb', 80);
            $table->string('state', 3);
            $table->char('postcode', 4);
            $table->string('instructions')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['company_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customer_profiles');
        Schema::dropIfExists('customers');
    }
};
