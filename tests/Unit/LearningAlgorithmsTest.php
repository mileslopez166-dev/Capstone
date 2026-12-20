<?php

namespace Tests\Unit;

use App\Support\RaschMeasurement;
use App\Support\SpacedRepetition;
use PHPUnit\Framework\TestCase;

class LearningAlgorithmsTest extends TestCase
{
    public function test_rasch_probability_and_map_estimates_are_bounded_and_directional(): void
    {
        $this->assertEquals(.5, RaschMeasurement::probability(0, 0));
        $this->assertGreaterThan(.5, RaschMeasurement::probability(1, 0));
        $this->assertLessThan(.5, RaschMeasurement::probability(0, 1));
        $this->assertSame(0.0, RaschMeasurement::ability([]));
        $correct = RaschMeasurement::ability(array_fill(0, 50, ['difficulty' => 0, 'correct' => true]));
        $wrong = RaschMeasurement::ability(array_fill(0, 50, ['difficulty' => 0, 'correct' => false]));
        $this->assertGreaterThan(0, $correct);
        $this->assertLessThanOrEqual(4, $correct);
        $this->assertLessThan(0, $wrong);
        $this->assertGreaterThanOrEqual(-4, $wrong);
        $this->assertEqualsWithDelta(-$correct, $wrong, .0001);
    }

    public function test_rasch_estimates_put_harder_items_higher_on_the_common_scale(): void
    {
        $responses = [];
        for ($person = 1; $person <= 30; $person++) {
            foreach ([1 => 24, 2 => 15, 3 => 6] as $item => $cutoff) {
                $responses[] = ['person' => $person, 'item' => $item, 'correct' => $person <= $cutoff];
            }
        }
        $items = RaschMeasurement::calibrate($responses);
        $this->assertLessThan($items[2], $items[1]);
        $this->assertGreaterThan($items[2], $items[3]);
        $this->assertEqualsWithDelta(0, array_sum($items), .001);
    }

    public function test_sm2_uses_one_six_and_ease_intervals_and_resets_after_failure(): void
    {
        $first = SpacedRepetition::next(0, 0, 2.5, 4);
        $second = SpacedRepetition::next($first['repetitions'], $first['interval_days'], $first['easiness'], 4);
        $third = SpacedRepetition::next($second['repetitions'], $second['interval_days'], $second['easiness'], 4);
        $this->assertSame(1, $first['interval_days']);
        $this->assertSame(6, $second['interval_days']);
        $this->assertSame(15, $third['interval_days']);
        $failed = SpacedRepetition::next(3, 15, 1.3, 1);
        $this->assertSame(['interval_days' => 1, 'repetitions' => 0, 'easiness' => 1.3], $failed);
    }
}
