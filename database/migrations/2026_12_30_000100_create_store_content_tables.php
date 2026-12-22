<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an online shop shows besides products: articles (tips and guides) and testimonials from customers.
 * Both belong to one company and only appear once staff publish them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title', 140);
            $table->string('slug', 160);
            $table->string('category', 40)->nullable();
            $table->string('excerpt', 300);
            $table->text('body');
            $table->string('cover_path')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'slug']);
            $table->index(['company_id', 'published_at']);
        });

        Schema::create('store_testimonials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('location', 80)->nullable();
            $table->string('quote', 600);
            $table->unsignedTinyInteger('rating')->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('published')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'published', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_testimonials');
        Schema::dropIfExists('store_articles');
    }
};
