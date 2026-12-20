<?php

namespace App\Support;

class SpacedRepetition
{
    public static function next(int $repetitions, int $interval, float $easiness, int $quality): array
    {
        $quality = max(0, min(5, $quality));
        $nextInterval = $quality < 3 ? 1 : match ($repetitions) {
            0 => 1, 1 => 6, default => (int) ceil($interval * $easiness),
        };
        $factor = max(1.3, $easiness + (.1 - (5 - $quality) * (.08 + (5 - $quality) * .02)));

        return [
            'interval_days' => min(3650, max(1, $nextInterval)),
            'repetitions' => $quality < 3 ? 0 : $repetitions + 1,
            'easiness' => round($factor, 4),
        ];
    }
}
