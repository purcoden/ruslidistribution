<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->string('metric', 20);
            $table->unsignedBigInteger('value');
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'month', 'metric']);
            $table->index(['company_id', 'month']);
        });

        // Indeks untuk laporan dan dashboard (periode penutupan, pengirim quotation, check-out kunjungan).
        Schema::table('opportunities', fn (Blueprint $t) => $t->index(['company_id', 'stage', 'closed_at'], 'opportunities_closed_index'));
        Schema::table('quotations', fn (Blueprint $t) => $t->index(['company_id', 'sent_at'], 'quotations_sent_index'));
        Schema::table('visits', fn (Blueprint $t) => $t->index(['company_id', 'status', 'checked_out_at'], 'visits_done_index'));
        Schema::table('customers', fn (Blueprint $t) => $t->index(['company_id', 'owner_id', 'created_at'], 'customers_owner_created_index'));
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->dropIndex('customers_owner_created_index'));
        Schema::table('visits', fn (Blueprint $t) => $t->dropIndex('visits_done_index'));
        Schema::table('quotations', fn (Blueprint $t) => $t->dropIndex('quotations_sent_index'));
        Schema::table('opportunities', fn (Blueprint $t) => $t->dropIndex('opportunities_closed_index'));
        Schema::dropIfExists('targets');
    }
};
