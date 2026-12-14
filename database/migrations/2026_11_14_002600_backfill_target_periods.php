<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Target yang sudah ada sebelum alur persetujuan dianggap sudah disetujui, agar tidak mendadak tersembunyi dari sales. */
    public function up(): void
    {
        foreach (DB::table('targets')->select('company_id', 'month')->distinct()->get() as $row) {
            DB::table('target_periods')->insertOrIgnore([
                'company_id' => $row->company_id, 'month' => $row->month, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void {}
};
