<?php

namespace App\Modules\Settings\Support;

use App\Modules\Settings\Models\MasterCurrency;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Menarik kurs terbaru (Rupiah per 1 unit) dan menulisnya ke mata uang yang kursnya berstatus otomatis.
 * Sumber utama open.er-api.com, cadangan frankfurter.dev. Kurs manual tidak pernah ditimpa.
 */
class CurrencyRateSync
{
    /** @return array{updated: list<string>, skipped: list<string>, source: string|null, error: string|null} */
    public function run(): array
    {
        $targets = MasterCurrency::query()->where('active', true)->where('auto_rate', true)->where('code', '!=', 'IDR')->get();
        $out = ['updated' => [], 'skipped' => [], 'source' => null, 'error' => null];

        if ($targets->isEmpty()) {
            return $out;
        }

        $codes = $targets->pluck('code')->all();
        [$rates, $source] = $this->fetch($codes);

        if ($rates === null) {
            $out['error'] = 'Layanan kurs tidak bisa dihubungi. Kurs lama tetap dipakai.';

            return $out;
        }

        $out['source'] = $source;

        foreach ($targets as $currency) {
            $perIdr = (float) ($rates[$currency->code] ?? 0);

            if ($perIdr <= 0) {
                $out['skipped'][] = $currency->code;

                continue;
            }

            $currency->forceFill(['rate_idr' => round(1 / $perIdr, 4), 'rate_updated_at' => now()])->save();
            $out['updated'][] = $currency->code;
        }

        return $out;
    }

    /**
     * @param  list<string>  $codes
     * @return array{0: array<string, float>|null, 1: string|null} nilai 1 IDR dalam tiap mata uang
     */
    private function fetch(array $codes): array
    {
        $attempts = [
            ['open.er-api.com', 'https://open.er-api.com/v6/latest/IDR', [], fn ($j) => ($j['result'] ?? '') === 'success' ? ($j['rates'] ?? null) : null],
            ['frankfurter.dev', 'https://api.frankfurter.dev/v1/latest', ['base' => 'IDR', 'symbols' => implode(',', $codes)], fn ($j) => $j['rates'] ?? null],
        ];

        foreach ($attempts as [$name, $url, $query, $extract]) {
            try {
                $response = Http::timeout(10)->retry(2, 300, throw: false)->acceptJson()->get($url, $query);
                $rates = $response->successful() ? $extract($response->json()) : null;

                if (is_array($rates) && $rates !== []) {
                    return [$rates, $name];
                }
            } catch (Throwable) {
                // Coba sumber berikutnya.
            }
        }

        return [null, null];
    }
}
