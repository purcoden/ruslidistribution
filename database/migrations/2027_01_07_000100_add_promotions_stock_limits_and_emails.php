<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Points for what a customer buys.
        Schema::table('companies', function (Blueprint $table) {
            $table->decimal('points_earn', 8, 2)->default(0)->after('points_signup');
            $table->json('email_settings')->nullable();
        });
        Schema::table('point_entries', fn (Blueprint $table) => $table->foreignId('invoice_id')->nullable()->after('sales_order_id')->constrained()->nullOnDelete());
        Schema::table('invoices', function (Blueprint $table) {
            // Points per dollar when the invoice was raised: a later change of the setting leaves it alone.
            $table->decimal('points_earn', 8, 2)->default(0);
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->unsignedTinyInteger('reminders_sent')->default(0);
        });

        // Deals that apply by themselves: buy X get Y, a percentage off, a number of items for one price.
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 10);
            $table->unsignedInteger('buy_quantity')->nullable();
            $table->unsignedInteger('get_quantity')->nullable();
            $table->decimal('percent', 5, 2)->nullable();
            $table->decimal('bundle_price', 12, 2)->nullable();
            $table->boolean('same_product')->default(true);
            $table->string('unit', 10)->nullable();
            $table->string('scope', 10)->default('products');
            $table->unsignedInteger('max_times')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'active']);
        });
        Schema::create('promotion_product', function (Blueprint $table) {
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['promotion_id', 'product_id']);
        });
        Schema::create('promotion_category', function (Blueprint $table) {
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_category_id')->constrained()->cascadeOnDelete();
            $table->primary(['promotion_id', 'product_category_id']);
        });
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('deal_discount', 12, 2)->default(0)->after('points_discount');
            $table->string('deal_label', 120)->nullable()->after('deal_discount');
        });
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('deal_discount', 12, 2)->default(0)->after('points_discount');
            $table->string('deal_label', 120)->nullable()->after('deal_discount');
        });

        // The most to keep of an item, and what staff were last warned about.
        Schema::table('variant_locations', function (Blueprint $table) {
            $table->decimal('max_quantity', 14, 3)->nullable()->after('min_quantity');
            $table->string('alerted', 4)->nullable();
        });

        // When customers were told about a new product. What is already in the shops isn't new.
        Schema::table('products', fn (Blueprint $table) => $table->timestamp('announced_at')->nullable());
        DB::table('products')->update(['announced_at' => now()]);
        // Permission to email offers: when it was given and where, so it can be shown later.
        Schema::table('customer_accounts', function (Blueprint $table) {
            $table->timestamp('news_consent_at')->nullable();
            $table->string('news_consent_source', 20)->nullable();
        });

        // Customers with a login already order from us; that relationship is their consent until they unsubscribe.
        DB::table('customer_accounts')->where('status', 'active')->update(['news_consent_at' => now(), 'news_consent_source' => 'relationship']);
        // Bills from before this feature aren't chased by themselves: staff may have agreed something about them.
        DB::table('invoices')->update(['reminders_sent' => 99]);

        // A starting value for ANA Food, like its other points settings: 1 point per $1.
        DB::table('companies')->where('code', 'FOOD')->whereNotNull('points_per_dollar')->update(['points_earn' => 1]);
    }

    public function down(): void
    {
        Schema::table('customer_accounts', fn (Blueprint $table) => $table->dropColumn(['news_consent_at', 'news_consent_source']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('announced_at'));
        Schema::table('variant_locations', fn (Blueprint $table) => $table->dropColumn(['max_quantity', 'alerted']));
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropColumn(['deal_discount', 'deal_label']));
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn(['deal_discount', 'deal_label']);
        });
        Schema::dropIfExists('promotion_category');
        Schema::dropIfExists('promotion_product');
        Schema::dropIfExists('promotions');
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['points_earn', 'emailed_at', 'reminded_at', 'reminders_sent']));
        Schema::table('point_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('invoice_id'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['points_earn', 'email_settings']));
    }
};
