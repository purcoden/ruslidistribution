<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('name', 60);
            $table->decimal('rate', 5, 2);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        // Existing companies get the same defaults as new ones (TaxCode::DEFAULTS).
        $now = now();

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            DB::table('tax_codes')->insert([
                ['company_id' => $companyId, 'code' => 'GST', 'name' => 'GST', 'rate' => 10, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $companyId, 'code' => 'FRE', 'name' => 'GST-free', 'rate' => 0, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_codes');
    }
};
