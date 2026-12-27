<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A company's own Square, PayPal or Wise account.
        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->boolean('sandbox')->default(false);
            $table->text('credentials')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'provider']);
        });

        // One attempt to pay by card or PayPal. It becomes a payment (receipt) once the provider says the money is in.
        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->char('token', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 20);
            $table->string('kind', 10);
            $table->boolean('sandbox')->default(false);
            $table->decimal('amount', 15, 2);
            $table->decimal('refunded', 15, 2)->default(0);
            $table->string('status', 10)->default('pending');
            $table->string('provider_ref', 191)->nullable();
            $table->string('provider_link', 191)->nullable();
            $table->string('provider_payment', 191)->nullable();
            $table->string('url', 1000)->nullable();
            $table->string('detail', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_payment']);
            $table->index(['status', 'checked_at']);
            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
        Schema::dropIfExists('payment_gateways');
    }
};
