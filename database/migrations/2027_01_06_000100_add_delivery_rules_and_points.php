<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Free delivery by distance and quantity, customer points, and "0 days" as the payment term customers start with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedSmallInteger('free_delivery_km')->nullable()->after('free_delivery_over');
            $table->unsignedInteger('free_delivery_min_qty')->nullable()->after('free_delivery_km');
            $table->string('free_delivery_match', 3)->default('any')->after('free_delivery_min_qty');
            $table->string('delivery_from_suburb', 80)->nullable()->after('free_delivery_match');
            $table->string('delivery_from_postcode', 4)->nullable()->after('delivery_from_suburb');
            $table->unsignedInteger('points_signup')->default(0);
            $table->unsignedInteger('points_per_dollar')->nullable();
            $table->unsignedInteger('points_min_redeem')->default(0);
            $table->unsignedTinyInteger('points_max_percent')->default(100);
        });

        Schema::create('point_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->integer('points');
            $table->string('note', 190)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->unsignedInteger('points_used')->default(0)->after('discount_percent');
            $table->decimal('points_discount', 12, 2)->default(0)->after('points_used');
        });
        Schema::table('sales_order_lines', fn (Blueprint $table) => $table->decimal('points_discount', 12, 2)->default(0)->after('list_price'));
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->decimal('points_discount', 12, 2)->default(0)->after('unit_price'));

        // The delivery fee is now entered with GST in it. Where it was entered without, customers keep paying the same.
        foreach (DB::table('companies')->where('gst_registered', true)->where('prices_include_gst', false)->where('delivery_fee', '>', 0)->get() as $company) {
            $rate = (float) (DB::table('tax_codes')->where('company_id', $company->id)->where('code', 'GST')->value('rate') ?? 10);
            DB::table('companies')->where('id', $company->id)->update(['delivery_fee' => round((float) $company->delivery_fee * (100 + $rate) / 100, 2)]);
        }

        // Starting values for ANA Food; staff change them in Settings → Web store.
        DB::table('companies')->where('code', 'FOOD')->update([
            'free_delivery_km' => 25, 'free_delivery_min_qty' => 5,
            'points_signup' => 100, 'points_per_dollar' => 20, 'points_min_redeem' => 100, 'points_max_percent' => 50,
        ]);

        // Customers without a term of their own pay straight away. A default staff chose themselves stays.
        foreach (DB::table('payment_terms')->where('is_default', true)->where('type', 'days')->where('days', 14)->get() as $old) {
            $now = DB::table('payment_terms')->where('company_id', $old->company_id)->where('type', 'days')->where('days', 0)->orderBy('id')->value('id');
            if ($now) {
                DB::table('payment_terms')->where('id', $old->id)->update(['is_default' => false]);
                DB::table('payment_terms')->where('id', $now)->update(['is_default' => true, 'active' => true]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropColumn('points_discount'));
        Schema::table('sales_order_lines', fn (Blueprint $table) => $table->dropColumn('points_discount'));
        Schema::table('sales_orders', fn (Blueprint $table) => $table->dropColumn(['points_used', 'points_discount']));
        Schema::dropIfExists('point_entries');
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn([
            'free_delivery_km', 'free_delivery_min_qty', 'free_delivery_match', 'delivery_from_suburb', 'delivery_from_postcode',
            'points_signup', 'points_per_dollar', 'points_min_redeem', 'points_max_percent',
        ]));
    }
};
