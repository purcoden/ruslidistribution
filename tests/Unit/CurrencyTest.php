<?php

namespace Tests\Unit;

use App\Support\Currency;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CurrencyTest extends TestCase
{
    /** @return array<string, array{string, mixed, ?int}> */
    public static function inputs(): array
    {
        return [
            'idr titik ribuan' => ['IDR', '10.000.000', 10_000_000],
            'idr koma ribuan' => ['IDR', '10,000,000', 10_000_000],
            'idr simbol' => ['IDR', 'Rp 1.500', 1500],
            'usd desimal titik' => ['USD', '1250.50', 125050],
            'usd desimal koma' => ['USD', '1.250,50', 125050],
            'usd ribuan koma' => ['USD', '1,250.50', 125050],
            'usd ribuan saja' => ['USD', '1.000', 100000],
            'usd satu desimal' => ['USD', '12.5', 1250],
            'usd bulat' => ['USD', '300', 30000],
            'usd koma desimal' => ['USD', '0,75', 75],
            'kosong' => ['USD', '', null],
            'negatif' => ['USD', '-5', null],
            'bukan angka' => ['EUR', 'abc', null],
        ];
    }

    #[DataProvider('inputs')]
    public function test_parse_user_input(string $currency, mixed $input, ?int $expected): void
    {
        $this->assertSame($expected, Currency::from($currency)->toMinor($input));
    }

    public function test_format(): void
    {
        $this->assertSame('Rp 10.000.000', Currency::from('IDR')->format(10_000_000));
        $this->assertSame('USD 1.250,50', Currency::from('USD')->format(125050));
        $this->assertSame('USD 0,05', Currency::from('USD')->format(5));
    }

    public function test_plain_roundtrip(): void
    {
        $this->assertSame('1250.5', Currency::from('USD')->plain(125050));
        $this->assertSame('1250', Currency::from('USD')->plain(125000));
        $this->assertSame('10000000', Currency::from('IDR')->plain(10_000_000));
        $this->assertSame(125050, Currency::from('USD')->toMinor(Currency::from('USD')->plain(125050)));
    }

    public function test_conversion_to_idr(): void
    {
        $this->assertSame(19_375_000, Currency::from('USD')->toIdr(125000, 15500));
        $this->assertSame(5_000_000, Currency::from('IDR')->toIdr(5_000_000, 99));
    }
}
