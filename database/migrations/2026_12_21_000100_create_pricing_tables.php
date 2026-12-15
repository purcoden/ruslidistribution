<?php

use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\PriceLevel;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->unsignedTinyInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('price_level_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('product_units')->cascadeOnDelete();
            $table->string('type', 8);
            $table->decimal('value', 12, 2);
            $table->timestamps();

            $table->index(['price_level_id', 'variant_id']);
        });

        Schema::create('customer_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('product_units')->cascadeOnDelete();
            $table->string('type', 8);
            $table->decimal('value', 12, 2);
            $table->date('valid_until')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'customer_id', 'variant_id']);
        });

        Schema::create('payment_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('type', 8);
            $table->unsignedSmallInteger('days')->default(0);
            $table->boolean('is_default')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedTinyInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('customer_profiles', function (Blueprint $table) {
            $table->foreignId('price_level_id')->nullable()->after('status')->constrained()->nullOnDelete();
            $table->foreignId('payment_term_id')->nullable()->after('price_level_id')->constrained()->nullOnDelete();
            $table->decimal('credit_limit', 12, 2)->nullable()->after('payment_term_id');
            $table->string('credit_policy', 8)->nullable()->after('credit_limit');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->string('credit_policy', 8)->default('approve');
        });

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            PriceLevel::createDefaults($companyId);
            PaymentTerm::createDefaults($companyId);
        }

        app()->call([new RolePermissionSeeder, 'run']);
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('credit_policy'));
        Schema::table('customer_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('price_level_id');
            $table->dropConstrainedForeignId('payment_term_id');
            $table->dropColumn(['credit_limit', 'credit_policy']);
        });
        Schema::dropIfExists('payment_terms');
        Schema::dropIfExists('customer_prices');
        Schema::dropIfExists('price_level_prices');
        Schema::dropIfExists('price_levels');
    }
};
