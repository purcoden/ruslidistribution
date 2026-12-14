<?php

namespace App\Support\Enums;

enum FlagRule: string
{
    case LowAccuracy = 'low_accuracy';
    case ClockSkew = 'clock_skew';
    case ImpossibleTravel = 'impossible_travel';
    case StalePhoto = 'stale_photo';
    case ShortVisit = 'short_visit';
    case OutOfRadius = 'out_of_radius';
    case OfflineSync = 'offline_sync';

    public function label(): string
    {
        return match ($this) {
            self::LowAccuracy => 'Akurasi GPS rendah',
            self::ClockSkew => 'Jam perangkat tidak sinkron',
            self::ImpossibleTravel => 'Perpindahan tidak masuk akal',
            self::StalePhoto => 'Foto bukan dari kamera langsung',
            self::ShortVisit => 'Durasi kunjungan terlalu singkat',
            self::OutOfRadius => 'Check-out di luar radius',
            self::OfflineSync => 'Dikirim setelah offline',
        };
    }
}
