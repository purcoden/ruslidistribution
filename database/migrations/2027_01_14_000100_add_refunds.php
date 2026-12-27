<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Refund requests. A product that isn't "refundable" can't be sent back because the customer changed their mind; goods
 * that are damaged, wrong or not as described can always be claimed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->boolean('refundable')->default(true)->after('web_visible'));

        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('refunds_on')->default(true);
            // Days after delivery to send goods back without a fault. 0: not possible.
            $table->unsignedSmallInteger('refund_days')->default(14);
            // One per line, shown to the customer.
            $table->text('refund_conditions')->nullable();
            $table->boolean('refund_photo')->default(true);
        });
        DB::table('companies')->update(['refund_conditions' => implode("\n", [
            'Unused, unopened and in the original packaging',
            'Sent back with the invoice or order number',
            'You pay the cost of sending it back',
        ])]);

        // Days to change their mind that this line was sold with; null: not possible.
        Schema::table('sales_order_lines', fn (Blueprint $table) => $table->unsignedSmallInteger('refund_days')->nullable());
        DB::table('sales_order_lines')->update(['refund_days' => 14]);

        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('number', 30);
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('requested');
            $table->string('reason', 30);
            $table->text('details')->nullable();
            // The conditions the customer agreed to, as they were that day.
            $table->text('conditions')->nullable();
            $table->json('photos')->nullable();
            $table->string('staff_note', 500)->nullable();
            // Null: asked for in the web store.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('method', 20)->nullable();
            // What was credited, and the part of it paid back in money.
            $table->decimal('credited', 15, 2)->default(0);
            $table->decimal('paid_back', 15, 2)->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
        });
        Schema::create('refund_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_line_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3);
        });
        Schema::table('invoices', fn (Blueprint $table) => $table->foreignId('refund_request_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropConstrainedForeignId('refund_request_id'));
        Schema::dropIfExists('refund_request_lines');
        Schema::dropIfExists('refund_requests');
        Schema::table('sales_order_lines', fn (Blueprint $table) => $table->dropColumn('refund_days'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['refunds_on', 'refund_days', 'refund_conditions', 'refund_photo']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('refundable'));
    }
};
