<?php

namespace App\Modules\Visits\Support;

use App\Support\Enums\FlagRule;
use Carbon\CarbonInterface;

/**
 * Aturan anti-curang yang murni (tanpa database) agar mudah diuji.
 * Hasilnya daftar temuan [rule, detail] yang membuat kunjungan masuk antrean review supervisor.
 */
final class IntegrityEvaluator
{
    /**
     * @param  array{lat: float, lng: float, accuracy_m: ?int, client_time: ?CarbonInterface, at: CarbonInterface, photo_taken_at: ?CarbonInterface}  $fix
     * @param  ?array{lat: float, lng: float, at: CarbonInterface}  $previous  titik check-in terakhir milik user yang sama
     * @return list<array{rule: FlagRule, detail: string}>
     */
    public function checkIn(array $fix, ?array $previous): array
    {
        $flags = [];
        $config = config('crm.visits');

        if ($fix['accuracy_m'] !== null && $fix['accuracy_m'] > $config['max_accuracy_m']) {
            $flags[] = $this->flag(FlagRule::LowAccuracy, "Akurasi GPS ±{$fix['accuracy_m']} m (batas {$config['max_accuracy_m']} m).");
        }

        if ($fix['client_time'] !== null) {
            $skew = (int) abs($fix['at']->diffInSeconds($fix['client_time'], false));

            if ($skew > $config['max_clock_skew_seconds']) {
                $flags[] = $this->flag(FlagRule::ClockSkew, "Jam perangkat berbeda {$skew} detik dari server.");
            }
        }

        if ($fix['photo_taken_at'] !== null) {
            $age = (int) abs($fix['at']->diffInMinutes($fix['photo_taken_at'], false));

            if ($age > $config['max_photo_age_minutes']) {
                $flags[] = $this->flag(FlagRule::StalePhoto, "Foto berisi EXIF yang diambil {$age} menit sebelum check-in.");
            }
        }

        if ($previous !== null) {
            $hours = max(abs($fix['at']->diffInSeconds($previous['at'], false)) / 3600, 1 / 3600);
            $km = Geo::distanceM($previous['lat'], $previous['lng'], $fix['lat'], $fix['lng']) / 1000;
            $speed = $km / $hours;

            if ($km >= 1 && $speed > $config['max_speed_kmh']) {
                $flags[] = $this->flag(FlagRule::ImpossibleTravel, sprintf('Pindah %.1f km dalam %s (≈ %d km/jam).', $km, $this->humanDuration($hours), $speed));
            }
        }

        return $flags;
    }

    /**
     * @return list<array{rule: FlagRule, detail: string}>
     */
    public function checkOut(CarbonInterface $checkedInAt, CarbonInterface $now, ?float $distanceM, ?int $accuracyM): array
    {
        $flags = [];
        $config = config('crm.visits');

        $minutes = (int) $checkedInAt->diffInMinutes($now, true);

        if ($minutes < $config['min_duration_minutes']) {
            $flags[] = $this->flag(FlagRule::ShortVisit, "Durasi {$minutes} menit (minimal {$config['min_duration_minutes']} menit).");
        }

        if ($distanceM !== null && $distanceM > $config['radius_m']) {
            $flags[] = $this->flag(FlagRule::OutOfRadius, sprintf('Check-out %d m dari lokasi customer (radius %d m).', $distanceM, $config['radius_m']));
        }

        if ($accuracyM !== null && $accuracyM > $config['max_accuracy_m']) {
            $flags[] = $this->flag(FlagRule::LowAccuracy, "Akurasi GPS check-out ±{$accuracyM} m.");
        }

        return $flags;
    }

    /**
     * @return array{rule: FlagRule, detail: string}
     */
    private function flag(FlagRule $rule, string $detail): array
    {
        return ['rule' => $rule, 'detail' => $detail];
    }

    private function humanDuration(float $hours): string
    {
        $minutes = (int) round($hours * 60);

        return $minutes < 60 ? "{$minutes} menit" : sprintf('%d jam %d menit', intdiv($minutes, 60), $minutes % 60);
    }
}
