<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('lost_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        $now = now();

        DB::table('lead_sources')->insert(collect(['Kunjungan sales', 'Referral', 'Website', 'WhatsApp', 'Import Excel', 'Lainnya'])
            ->map(fn (string $name) => ['name' => $name, 'active' => true, 'created_at' => $now, 'updated_at' => $now])
            ->all());

        DB::table('lost_reasons')->insert(collect(['Harga lebih tinggi', 'Transit time', 'Sudah terikat forwarder lain', 'Tidak ada respons', 'Lainnya'])
            ->map(fn (string $name) => ['name' => $name, 'active' => true, 'created_at' => $now, 'updated_at' => $now])
            ->all());
    }

    public function down(): void
    {
        Schema::dropIfExists('lost_reasons');
        Schema::dropIfExists('lead_sources');
    }
};
