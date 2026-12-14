<?php

namespace Tests\Unit;

use App\Support\Abn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AbnTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function numbers(): array
    {
        return [
            'spaced' => ['51 824 753 556', true],
            'digits only' => ['51824753556', true],
            'dashes' => ['51-824-753-556', true],
            'wrong check digit' => ['51 824 753 557', false],
            'too short' => ['5182475355', false],
            'too long' => ['518247535561', false],
            'leading zero' => ['01 824 753 556', false],
            'empty' => ['', false],
        ];
    }

    #[DataProvider('numbers')]
    public function test_validates_the_check_digits(string $abn, bool $valid): void
    {
        $this->assertSame($valid, Abn::isValid($abn));
    }

    public function test_formats_as_two_three_three_three(): void
    {
        $this->assertSame('51 824 753 556', Abn::format('51824753556'));
        $this->assertSame('51824753556', Abn::normalise(' 51 824-753 556 '));
        $this->assertSame('123', Abn::format('123'));
    }
}
