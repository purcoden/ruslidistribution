<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customers bring in customers. Every paid invoice gives points to the person who referred the buyer, to the one who
 * referred them, and so on, for as many levels as the company sets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('referrals_on')->default(false);
            // Points per $1 for each level: [0.5, 0.25] is half a point to the referrer and a quarter to theirs.
            $table->json('referral_levels')->nullable();
        });
        Schema::table('customer_profiles', function (Blueprint $table) {
            $table->string('referral_code', 12)->nullable()->unique();
            $table->foreignId('referred_by_id')->nullable()->constrained('customer_profiles')->nullOnDelete();
            $table->timestamp('referred_at')->nullable();
        });
        // Who gets what from this invoice, fixed when it is raised: [{id, level, rate}].
        Schema::table('invoices', fn (Blueprint $table) => $table->json('referral_shares')->nullable());
        Schema::table('point_entries', fn (Blueprint $table) => $table->unsignedTinyInteger('level')->nullable()->after('kind'));

        // Suggested values. Every shop starts with referrals off.
        DB::table('companies')->update(['referral_levels' => json_encode([0.5, 0.25, 0.1])]);

        $used = [];
        DB::table('customer_profiles')->select('id')->orderBy('id')->each(function ($profile) use (&$used) {
            do {
                $code = '';
                for ($i = 0; $i < 7; $i++) {
                    $code .= 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)];
                }
            } while (isset($used[$code]));
            $used[$code] = true;
            DB::table('customer_profiles')->where('id', $profile->id)->update(['referral_code' => $code]);
        });
    }

    public function down(): void
    {
        Schema::table('point_entries', fn (Blueprint $table) => $table->dropColumn('level'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('referral_shares'));
        Schema::table('customer_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by_id');
            $table->dropUnique(['referral_code']);
            $table->dropColumn(['referral_code', 'referred_at']);
        });
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['referrals_on', 'referral_levels']));
    }
};
