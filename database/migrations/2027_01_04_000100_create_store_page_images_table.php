<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pictures behind the title of an online shop's pages (About, Contact, Cart…). A page without any shows the shop's standard pictures.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_page_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('page', 30);
            $table->string('path');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'page', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_page_images');
    }
};
