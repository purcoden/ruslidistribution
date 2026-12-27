<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Price levels as customer tiers: where new customers start and when they move up by themselves. */
    public function up(): void
    {
        Schema::table('price_levels', fn (Blueprint $table) => $table->decimal('reach_at', 12, 2)->nullable()->after('discount_percent'));
        Schema::table('companies', function (Blueprint $table) {
            $table->foreignId('starting_level_id')->nullable()->constrained('price_levels')->nullOnDelete();
            $table->string('level_up_by', 10)->default('orders');
        });
        Schema::table('customer_profiles', fn (Blueprint $table) => $table->boolean('level_locked')->default(false)->after('price_level_id'));

        // New ANA Food customers start on the first level. Customers it already has keep the prices they have.
        $food = DB::table('companies')->where('code', config('store.company'))->value('id');
        $first = $food ? DB::table('price_levels')->where('company_id', $food)->where('active', true)->orderBy('sort')->orderBy('id')->value('id') : null;
        if ($first) {
            DB::table('companies')->where('id', $food)->update(['starting_level_id' => $first]);
        }
    }

    public function down(): void
    {
        Schema::table('customer_profiles', fn (Blueprint $table) => $table->dropColumn('level_locked'));
        Schema::table('companies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('starting_level_id');
            $table->dropColumn('level_up_by');
        });
        Schema::table('price_levels', fn (Blueprint $table) => $table->dropColumn('reach_at'));
    }
};
