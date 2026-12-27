<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Set only for people who ordered without an account. Apart from "email", which is unique and belongs to one known customer. */
    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->string('guest_email')->nullable()->index()->after('email'));
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['guest_email']);
            $table->dropColumn('guest_email');
        });
    }
};
