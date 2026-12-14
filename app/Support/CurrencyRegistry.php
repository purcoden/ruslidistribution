<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Daftar mata uang dari tabel currencies, dimuat sekali per permintaan (scoped).
 * Bila tabel belum ada atau kosong, dipakai daftar bawaan agar kode lama tetap jalan.
 */
final class CurrencyRegistry
{
    private const DEFAULTS = [['IDR', 'Rupiah', 0], ['USD', 'Dolar AS', 2], ['SGD', 'Dolar Singapura', 2], ['EUR', 'Euro', 2], ['CNY', 'Yuan', 2]];

    /** @var array<string, Currency>|null */
    private ?array $all = null;

    /** @return array<string, Currency> semua mata uang (termasuk nonaktif), urut sesuai konfigurasi */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        try {
            $rows = DB::table('currencies')->orderBy('sort')->orderBy('code')->get();
        } catch (Throwable) {
            $rows = collect();
        }

        $list = [];

        if ($rows->isEmpty()) {
            foreach (self::DEFAULTS as [$code, $name, $exp]) {
                $list[$code] = new Currency($code, $name, $exp, null, true, null);
            }
        }

        foreach ($rows as $row) {
            $list[$row->code] = new Currency($row->code, $row->name, (int) $row->exponent, $row->rate_idr !== null ? (float) $row->rate_idr : null, (bool) $row->active, $row->rate_updated_at);
        }

        return $this->all = $list;
    }
}
