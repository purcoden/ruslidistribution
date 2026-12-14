<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->string('preheader', 150)->nullable()->after('subject_variants');
            $table->json('blocks')->nullable()->after('preheader');
        });

        Schema::table('campaign_recipients', function (Blueprint $table) {
            $table->dateTime('clicked_at')->nullable()->after('read_at');
        });

        Schema::create('campaign_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('preheader', 150)->nullable();
            $table->json('blocks');
            $table->timestamps();

            $table->index('company_id');
        });

        Schema::create('campaign_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('campaign_recipients')->cascadeOnDelete();
            $table->string('url', 2000);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['campaign_id', 'recipient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_clicks');
        Schema::dropIfExists('campaign_templates');
        Schema::table('campaign_recipients', fn (Blueprint $t) => $t->dropColumn('clicked_at'));
        Schema::table('campaigns', fn (Blueprint $t) => $t->dropColumn(['preheader', 'blocks']));
    }
};
