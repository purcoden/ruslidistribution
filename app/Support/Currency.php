<?php

namespace App\Support;

use Illuminate\Container\Container;

/**
 * Mata uang quotation. Daftar, nama, dan kurs diatur di Konfigurasi > Currency (tabel currencies).
 * Jumlah disimpan sebagai bilangan bulat satuan terkecil (Rupiah utuh, sen untuk lainnya)
 * agar hitungan tidak memakai pecahan.
 */
final class Currency implements \Stringable
{
    public const BASE = 'IDR';

    public function __construct(
        public readonly string $value,
        public readonly string $name,
        public readonly int $exp,
        public readonly ?float $rate,
        public readonly bool $active,
        public readonly ?string $rateUpdatedAt,
    ) {}

    /** @return array<string, self> */
    public static function all(): array
    {
        $container = Container::getInstance();
        $container->bound(CurrencyRegistry::class) || $container->scoped(CurrencyRegistry::class);

        return $container->make(CurrencyRegistry::class)->all();
    }

    /** Buang daftar yang sudah dimuat (dipanggil setelah konfigurasi currency berubah). */
    public static function flush(): void
    {
        Container::getInstance()->forgetInstance(CurrencyRegistry::class);
    }

    /** @return list<self> hanya yang aktif, untuk pilihan di form */
    public static function active(): array
    {
        return array_values(array_filter(self::all(), fn (self $c) => $c->active));
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function base(): self
    {
        return self::all()[self::BASE] ?? new self(self::BASE, 'Rupiah', 0, null, true, null);
    }

    public static function tryFrom(?string $code): ?self
    {
        return self::all()[mb_strtoupper(trim((string) $code))] ?? null;
    }

    public static function from(string $code): self
    {
        return self::tryFrom($code) ?? throw new \ValueError('Mata uang "'.$code.'" tidak ada di daftar.');
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function exponent(): int
    {
        return $this->exp;
    }

    public function label(): string
    {
        return $this->value.' · '.$this->name;
    }

    public function isBase(): bool
    {
        return $this->value === self::BASE;
    }

    /**
     * Format tampilan: "Rp 10.000.000" atau "USD 1.250,50".
     */
    public function format(int|float|string|null $minor): string
    {
        $value = ((int) $minor) / (10 ** $this->exponent());
        $number = number_format($value, $this->exponent(), ',', '.');

        return ($this->isBase() ? 'Rp ' : $this->value.' ').$number;
    }

    /**
     * Angka biasa (tanpa simbol) untuk mengisi kembali field form, titik sebagai desimal.
     */
    public function plain(int|float|string|null $minor): string
    {
        if ($minor === null || $minor === '') {
            return '';
        }

        $value = ((int) $minor) / (10 ** $this->exponent());

        return $this->exponent() === 0 ? (string) (int) $value : rtrim(rtrim(number_format($value, $this->exponent(), '.', ''), '0'), '.');
    }

    /**
     * Ubah isian pengguna ("10.000.000", "1.250,50", "1250.5") menjadi satuan terkecil; null bila bukan angka.
     */
    public function toMinor(mixed $input): ?int
    {
        if (is_int($input)) {
            return $input * (10 ** $this->exponent());
        }

        $text = preg_replace('/[^\d.,-]/', '', trim((string) $input));

        if ($text === null || $text === '' || str_contains($text, '-')) {
            return null;
        }

        if ($this->exponent() === 0) {
            return (int) preg_replace('/\D/', '', $text);
        }

        $number = $this->normaliseDecimal($text);

        return $number === null ? null : (int) round($number * (10 ** $this->exponent()));
    }

    /**
     * Angka desimal bebas format (untuk kurs): "15.500,50", "15500.5", "16000".
     */
    public static function parseNumber(mixed $input): ?float
    {
        $text = preg_replace('/[^\d.,]/', '', trim((string) $input));

        return $text === null || $text === '' ? null : self::base()->normaliseDecimal($text);
    }

    private function normaliseDecimal(string $text): ?float
    {
        $lastDot = strrpos($text, '.');
        $lastComma = strrpos($text, ',');
        $decimalAt = match (true) {
            $lastDot !== false && $lastComma !== false => max($lastDot, $lastComma),
            $lastComma !== false => substr_count($text, ',') === 1 && strlen($text) - $lastComma - 1 <= 2 ? $lastComma : null,
            $lastDot !== false => substr_count($text, '.') === 1 && strlen($text) - $lastDot - 1 <= 2 ? $lastDot : null,
            default => null,
        };

        $int = preg_replace('/\D/', '', $decimalAt === null ? $text : substr($text, 0, $decimalAt));
        $frac = $decimalAt === null ? '' : preg_replace('/\D/', '', substr($text, $decimalAt + 1));

        if ($int === '' && $frac === '') {
            return null;
        }

        return (float) (($int === '' ? '0' : $int).($frac === '' ? '' : '.'.$frac));
    }

    /**
     * Nilai dalam Rupiah (satuan utuh) dari jumlah satuan terkecil dan kurs (Rupiah per 1 unit).
     */
    public function toIdr(int $minor, float $rate): int
    {
        return (int) round($minor / (10 ** $this->exponent()) * ($this->isBase() ? 1 : $rate));
    }
}
