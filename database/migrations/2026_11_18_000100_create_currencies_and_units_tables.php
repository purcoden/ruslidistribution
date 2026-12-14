<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3)->unique();
            $table->string('name', 60);
            $table->unsignedTinyInteger('exponent')->default(2);
            $table->decimal('rate_idr', 18, 4)->nullable();
            $table->boolean('auto_rate')->default(true);
            $table->timestamp('rate_updated_at')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name', 30)->unique();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        $now = now();

        foreach ([['IDR', 'Rupiah', 0, false], ['USD', 'Dolar AS', 2, true], ['SGD', 'Dolar Singapura', 2, true], ['EUR', 'Euro', 2, true], ['CNY', 'Yuan', 2, true]] as $i => [$code, $name, $exp, $auto]) {
            DB::table('currencies')->insert(['code' => $code, 'name' => $name, 'exponent' => $exp, 'auto_rate' => $auto, 'active' => true, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        $units = [
            // Kontainer dan laut
            'per kontainer', 'per kontainer 20ft', 'per kontainer 40ft', 'per kontainer 40HC', 'per kontainer 45HC', 'per kontainer reefer',
            'per B/L', 'per CBM', 'per W/M', 'per ton', 'per shipment', 'per voyage', 'per vessel call',
            // Udara
            'per kg', 'per chargeable kg', 'per AWB', 'per koli', 'per pallet', 'per karton', 'per drum', 'per roll', 'per bundle',
            // Darat dan trucking
            'per trip', 'per rit', 'per truk', 'per CDE', 'per CDD', 'per Fuso', 'per Wingbox', 'per trailer 20ft', 'per trailer 40ft', 'per km', 'per titik bongkar',
            // Kepabeanan dan dokumen
            'per dokumen', 'per PIB', 'per PEB', 'per invoice', 'per HS code', 'per sertifikat', 'per surat', 'per lembar', 'per container seal',
            // Gudang dan handling
            'per pallet per hari', 'per CBM per hari', 'per m2 per bulan', 'per kontainer per hari', 'per handling', 'per lot', 'per set', 'per unit', 'per pcs', 'per paket',
            // Waktu
            'per jam', 'per hari', 'per minggu', 'per bulan', 'per tahun',
            // Biaya tambahan
            'per demurrage day', 'per detention day', 'per lift on/off', 'per stuffing', 'per stripping', 'per inspeksi', 'per asuransi',
        ];

        // Satuan yang sudah dipakai di quotation lama ikut masuk daftar agar tetap tampil di form.
        $used = DB::table('quotation_items')->whereNotNull('unit')->where('unit', '!=', '')->distinct()->pluck('unit')->all();

        foreach (array_values(array_unique(array_merge($units, array_map('trim', $used)))) as $i => $name) {
            DB::table('units')->insert(['name' => mb_substr($name, 0, 30), 'active' => true, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
        Schema::dropIfExists('currencies');
    }
};
