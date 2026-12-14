<?php

namespace App\Modules\Analytics\Support;

use Carbon\CarbonImmutable;

/**
 * Rentang tanggal laporan. Selalu mulai dari awal hari dan berakhir di akhir hari (zona waktu aplikasi).
 */
final class Period
{
    public function __construct(public readonly CarbonImmutable $from, public readonly CarbonImmutable $to) {}

    public static function month(?string $ym = null): self
    {
        $start = $ym && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)
            ? CarbonImmutable::createFromFormat('Y-m-d', $ym.'-01')->startOfDay()
            : CarbonImmutable::now()->startOfMonth();

        return new self($start, $start->endOfMonth());
    }

    public static function range(?string $from, ?string $to): self
    {
        $valid = fn (?string $d) => $d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        $start = $valid($from) ? CarbonImmutable::parse($from)->startOfDay() : CarbonImmutable::now()->startOfMonth();
        $end = $valid($to) ? CarbonImmutable::parse($to)->endOfDay() : CarbonImmutable::now()->endOfDay();

        return $end->lt($start) ? new self($end->startOfDay(), $start->endOfDay()) : new self($start, $end);
    }

    public function label(): string
    {
        return $this->from->translatedFormat('j M Y').' – '.$this->to->translatedFormat('j M Y');
    }
}
