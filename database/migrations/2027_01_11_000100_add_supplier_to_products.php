<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The supplier a product normally comes from. Products ordered before start with the supplier they were last ordered from. */
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->foreignId('supplier_id')->nullable()->after('brand_id')->constrained()->nullOnDelete());

        DB::table('supplier_variants as s')->join('product_variants as v', 'v.id', '=', 's.variant_id')
            ->orderBy('s.last_ordered_at')->orderBy('s.id')->pluck('s.supplier_id', 'v.product_id')
            ->each(fn ($supplierId, $productId) => DB::table('products')->where('id', $productId)->update(['supplier_id' => $supplierId]));
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('supplier_id'));
    }
};
