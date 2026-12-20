<?php

namespace App\Support;

class RaschMeasurement
{
    public static function probability(float $theta, float $difficulty): float
    {
        return 1 / (1 + exp(-max(-20, min(20, $theta - $difficulty))));
    }

    public static function ability(array $responses): float
    {
        $theta = 0.0;
        // MAP estimate with a zero-centred N(0, 2^2) prior. Fixed item parameters
        // and bounded Newton steps keep all-correct/all-wrong estimates finite.
        for ($iteration = 0; $iteration < 40; $iteration++) {
            $gradient = -$theta / 4;
            $information = .25;
            foreach ($responses as $row) {
                $p = self::probability($theta, (float) $row['difficulty']);
                $gradient += (int) $row['correct'] - $p;
                $information += $p * (1 - $p);
            }
            $change = max(-1, min(1, $gradient / $information));
            $theta = max(-4, min(4, $theta + $change));
            if (abs($change) < .00001) break;
        }

        return round($theta, 4);
    }

    public static function calibrate(array $responses): array
    {
        $people = array_fill_keys(array_column($responses, 'person'), 0.0);
        $items = array_fill_keys(array_column($responses, 'item'), 0.0);
        $byPerson = $byItem = [];
        foreach ($responses as $row) {
            $byPerson[$row['person']][] = $row;
            $byItem[$row['item']][] = $row;
        }
        for ($iteration = 0; $iteration < 60; $iteration++) {
            foreach ($people as $person => $theta) {
                $people[$person] = self::ability(array_map(fn ($row) => ['difficulty' => $items[$row['item']], 'correct' => $row['correct']], $byPerson[$person]));
            }
            foreach ($items as $item => $b) {
                $gradient = -$b / 4;
                $information = .25;
                foreach ($byItem[$item] as $row) {
                    $p = self::probability($people[$row['person']], $b);
                    $gradient += $p - (int) $row['correct'];
                    $information += $p * (1 - $p);
                }
                $items[$item] = max(-4, min(4, $b + max(-.5, min(.5, $gradient / $information))));
            }
            $mean = array_sum($items) / max(1, count($items));
            foreach ($items as $key => $b) $items[$key] = max(-4, min(4, $b - $mean));
        }

        return array_map(fn ($b) => round($b, 4), $items);
    }
}
