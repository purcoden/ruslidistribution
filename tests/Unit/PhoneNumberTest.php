<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    /**
     * @return array<string, array{0: ?string, 1: ?string}>
     */
    public static function numbers(): array
    {
        return [
            'format lokal' => ['0812-3456-7890', '6281234567890'],
            'dengan plus' => ['+62 812 3456 7890', '6281234567890'],
            'awalan 62' => ['6281234567890', '6281234567890'],
            'tanpa nol' => ['81234567890', '6281234567890'],
            'awalan 00' => ['0062 812 3456 7890', '6281234567890'],
            'telepon kantor' => ['(021) 5551234', '62215551234'],
            'kosong' => ['', null],
            'null' => [null, null],
            'huruf saja' => ['abc', null],
            'terlalu pendek' => ['0812', null],
            'terlalu panjang' => ['08123456789012345678', null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_it_normalizes_to_e164_without_plus(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }
}
