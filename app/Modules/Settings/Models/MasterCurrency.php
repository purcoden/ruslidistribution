<?php

namespace App\Modules\Settings\Models;

use App\Support\Currency;
use Illuminate\Database\Eloquent\Model;

/** Baris konfigurasi mata uang (tabel currencies). Dibaca aplikasi lewat App\Support\Currency. */
class MasterCurrency extends Model
{
    protected $table = 'currencies';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn () => Currency::flush());
        static::deleted(fn () => Currency::flush());
    }

    protected function casts(): array
    {
        return ['auto_rate' => 'boolean', 'active' => 'boolean', 'exponent' => 'integer', 'rate_idr' => 'float', 'rate_updated_at' => 'datetime'];
    }

    public function isBase(): bool
    {
        return $this->code === 'IDR';
    }
}
