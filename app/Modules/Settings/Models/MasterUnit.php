<?php

namespace App\Modules\Settings\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Satuan harga (per kontainer, per trip, ...). Daftar ini jadi pilihan di semua form yang memakai satuan. */
class MasterUnit extends Model
{
    protected $table = 'units';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'sort' => 'integer'];
    }

    /** @return list<string> */
    public static function activeNames(): array
    {
        try {
            return DB::table('units')->where('active', true)->orderBy('sort')->orderBy('name')->pluck('name')->all();
        } catch (Throwable) {
            return [];
        }
    }
}
