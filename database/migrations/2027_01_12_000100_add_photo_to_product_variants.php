<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One of the product's photos. Variants may share it, such as every size of the same colour.
        Schema::table('product_variants', function (Blueprint $table) {
            $table->foreignId('photo_id')->nullable()->after('options')->constrained('product_photos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('photo_id');
        });
    }
};
