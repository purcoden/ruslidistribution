<?php

namespace Tests\Unit;

use App\Modules\Visits\Support\IntegrityEvaluator;
use App\Support\Enums\FlagRule;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class IntegrityEvaluatorTest extends TestCase
{
    private IntegrityEvaluator $evaluator;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();

        $this->evaluator = new IntegrityEvaluator;
        $this->now = CarbonImmutable::parse('2026-11-14 10:00:00');
    }

    /** @return array<string, mixed> */
    private function fix(array $override = []): array
    {
        return $override + ['lat' => -6.2, 'lng' => 106.8, 'accuracy_m' => 20, 'client_time' => $this->now, 'at' => $this->now, 'photo_taken_at' => null];
    }

    /** @param list<array{rule: FlagRule, detail: string}> $flags @return list<string> */
    private function rules(array $flags): array
    {
        return array_map(fn ($f) => $f['rule']->value, $flags);
    }

    public function test_clean_check_in_has_no_flags(): void
    {
        $this->assertSame([], $this->evaluator->checkIn($this->fix(), null));
    }

    public function test_low_accuracy_is_flagged_at_the_threshold(): void
    {
        $this->assertSame([], $this->evaluator->checkIn($this->fix(['accuracy_m' => 100]), null));
        $this->assertSame(['low_accuracy'], $this->rules($this->evaluator->checkIn($this->fix(['accuracy_m' => 101]), null)));
    }

    public function test_clock_skew_is_flagged_both_directions(): void
    {
        $this->assertSame([], $this->evaluator->checkIn($this->fix(['client_time' => $this->now->subSeconds(120)]), null));
        $this->assertSame(['clock_skew'], $this->rules($this->evaluator->checkIn($this->fix(['client_time' => $this->now->subSeconds(400)]), null)));
        $this->assertSame(['clock_skew'], $this->rules($this->evaluator->checkIn($this->fix(['client_time' => $this->now->addHours(2)]), null)));
    }

    public function test_old_exif_photo_is_flagged(): void
    {
        $this->assertSame([], $this->evaluator->checkIn($this->fix(['photo_taken_at' => $this->now->subMinutes(5)]), null));
        $this->assertSame(['stale_photo'], $this->rules($this->evaluator->checkIn($this->fix(['photo_taken_at' => $this->now->subDay()]), null)));
    }

    public function test_impossible_travel_is_flagged(): void
    {
        // Jakarta -> Surabaya (~660 km) dalam 30 menit.
        $previous = ['lat' => -6.2088, 'lng' => 106.8456, 'at' => $this->now->subMinutes(30)];
        $flags = $this->evaluator->checkIn($this->fix(['lat' => -7.2575, 'lng' => 112.7521]), $previous);

        $this->assertSame(['impossible_travel'], $this->rules($flags));
    }

    public function test_plausible_travel_is_not_flagged(): void
    {
        // ~15 km dalam 1 jam.
        $previous = ['lat' => -6.2088, 'lng' => 106.8456, 'at' => $this->now->subHour()];

        $this->assertSame([], $this->evaluator->checkIn($this->fix(['lat' => -6.3, 'lng' => 106.9]), $previous));
    }

    public function test_two_nearby_check_ins_at_the_same_time_are_not_flagged(): void
    {
        $previous = ['lat' => -6.2, 'lng' => 106.8, 'at' => $this->now];

        $this->assertSame([], $this->evaluator->checkIn($this->fix(), $previous));
    }

    public function test_check_out_flags_short_visit_and_far_location(): void
    {
        $flags = $this->evaluator->checkOut($this->now->subMinutes(2), $this->now, 900, 30);

        $this->assertEqualsCanonicalizing(['short_visit', 'out_of_radius'], $this->rules($flags));
        $this->assertSame([], $this->evaluator->checkOut($this->now->subMinutes(40), $this->now, 30, 30));
        $this->assertSame([], $this->evaluator->checkOut($this->now->subMinutes(40), $this->now, null, null));
    }
}
