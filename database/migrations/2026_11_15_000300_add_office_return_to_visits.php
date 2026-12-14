<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dateTime('returned_office_at')->nullable();
            $table->decimal('return_lat', 10, 7)->nullable();
            $table->decimal('return_lng', 10, 7)->nullable();
            $table->unsignedSmallInteger('return_accuracy_m')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visits', fn (Blueprint $t) => $t->dropColumn(['returned_office_at', 'return_lat', 'return_lng', 'return_accuracy_m']));
    }
};
