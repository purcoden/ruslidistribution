<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title', 80);
        });

        Schema::table('quotation_items', function (Blueprint $table) {
            $table->foreignId('section_id')->nullable()->after('quotation_id')->constrained('quotation_sections')->nullOnDelete();
            // Kosong = mata uang dokumen.
            $table->char('currency', 3)->nullable()->after('unit');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->char('fx_currency', 3)->nullable()->after('exchange_rate');
            $table->decimal('fx_rate', 16, 4)->default(0)->after('fx_currency');
            $table->unsignedBigInteger('subtotal_fx')->default(0)->after('subtotal');
            $table->string('incoterm', 10)->nullable()->after('title');
            $table->string('incoterm_place', 80)->nullable()->after('incoterm');
            $table->json('pdf_options')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', fn (Blueprint $t) => $t->dropColumn(['fx_currency', 'fx_rate', 'subtotal_fx', 'incoterm', 'incoterm_place', 'pdf_options']));
        Schema::table('quotation_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('section_id');
            $t->dropColumn('currency');
        });
        Schema::dropIfExists('quotation_sections');
    }
};
