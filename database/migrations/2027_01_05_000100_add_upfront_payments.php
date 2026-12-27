<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Orders paid before delivery, payments recorded against an order before its invoice exists, the bank details
 * customers pay to, which ways to pay a web store offers, and a "0 days" term for companies that have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->json('web_payment_methods')->nullable();
            $table->string('bank_account_name', 120)->nullable();
            $table->string('bank_bsb', 7)->nullable();
            $table->string('bank_account_number', 12)->nullable();
            $table->string('payid', 120)->nullable();
        });

        Schema::table('sales_orders', fn (Blueprint $table) => $table->boolean('pay_first')->default(false)->after('payment_method'));

        Schema::table('payments', fn (Blueprint $table) => $table->foreignId('sales_order_id')->nullable()->after('customer_id')->constrained()->nullOnDelete());

        foreach (DB::table('payment_terms')->distinct()->pluck('company_id') as $companyId) {
            $terms = DB::table('payment_terms')->where('company_id', $companyId);
            if ((clone $terms)->where(fn ($q) => $q->where('name', '0 days')->orWhere(fn ($q) => $q->where('type', 'days')->where('days', 0)))->exists()) {
                continue;
            }
            DB::table('payment_terms')->insert([
                'company_id' => $companyId, 'name' => '0 days', 'type' => 'days', 'days' => 0, 'is_default' => false, 'active' => true,
                'sort' => (int) (clone $terms)->min('sort'), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('sales_order_id'));
        Schema::table('sales_orders', fn (Blueprint $table) => $table->dropColumn('pay_first'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['web_payment_methods', 'bank_account_name', 'bank_bsb', 'bank_account_number', 'payid']));
    }
};
