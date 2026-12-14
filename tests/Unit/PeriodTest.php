<?php

namespace Tests\Unit;

use App\Modules\Analytics\Support\Period;
use PHPUnit\Framework\TestCase;

class PeriodTest extends TestCase
{
    public function test_month_spans_the_whole_month_and_falls_back_for_bad_input(): void
    {
        $p = Period::month('2026-02');
        $this->assertSame('2026-02-01 00:00:00', $p->from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-02-28 23:59:59', $p->to->format('Y-m-d H:i:s'));

        $this->assertSame(now()->format('Y-m'), Period::month('2026-13')->from->format('Y-m'));
        $this->assertSame(now()->format('Y-m'), Period::month('ngawur')->from->format('Y-m'));
        $this->assertSame(now()->format('Y-m'), Period::month(null)->from->format('Y-m'));
    }

    public function test_range_is_inclusive_swaps_reversed_dates_and_ignores_garbage(): void
    {
        $p = Period::range('2026-03-10', '2026-03-12');
        $this->assertSame('2026-03-12 23:59:59', $p->to->format('Y-m-d H:i:s'));

        $r = Period::range('2026-03-12', '2026-03-10');
        $this->assertSame('2026-03-10', $r->from->format('Y-m-d'));
        $this->assertSame('2026-03-12', $r->to->format('Y-m-d'));

        $this->assertSame(now()->startOfMonth()->format('Y-m-d'), Period::range('xx', '99')->from->format('Y-m-d'));
    }
}
