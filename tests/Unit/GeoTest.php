<?php

namespace Tests\Unit;

use App\Modules\Visits\Support\Geo;
use PHPUnit\Framework\TestCase;

class GeoTest extends TestCase
{
    public function test_same_point_is_zero(): void
    {
        $this->assertEqualsWithDelta(0, Geo::distanceM(-6.2, 106.8, -6.2, 106.8), 0.001);
    }

    public function test_jakarta_to_surabaya_is_about_660_km(): void
    {
        $km = Geo::distanceM(-6.2088, 106.8456, -7.2575, 112.7521) / 1000;

        $this->assertEqualsWithDelta(660, $km, 15);
    }

    public function test_one_millidegree_of_latitude_is_about_111_meters(): void
    {
        $this->assertEqualsWithDelta(111.2, Geo::distanceM(0, 0, 0.001, 0), 0.5);
    }

    public function test_distance_is_symmetric(): void
    {
        $this->assertEqualsWithDelta(Geo::distanceM(-6.2, 106.8, -7.3, 112.7), Geo::distanceM(-7.3, 112.7, -6.2, 106.8), 0.001);
    }
}
