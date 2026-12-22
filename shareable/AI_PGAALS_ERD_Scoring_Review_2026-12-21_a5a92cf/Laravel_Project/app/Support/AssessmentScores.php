<?php

namespace App\Support;

use App\Models\AssessmentSubmission;

class AssessmentScores
{
    public static function isConfirmed(AssessmentSubmission $submission): bool
    {
        if (! $submission->submitted_at || self::percentage($submission) === null) {
            return false;
        }
        $result = PhilIri::forSubmission($submission);
        if (($result['assessment_type'] ?? $submission->assessment?->assessment_type) === 'oral_reading') {
            return ! empty($result['reviewed_at'])
                && (int) ($result['reviewed_by'] ?? 0) > 0
                && (int) $result['reviewed_by'] === (int) $submission->assessment?->created_by;
        }

        return true;
    }

    public static function percentage(AssessmentSubmission $submission): ?int
    {
        $result = PhilIri::forSubmission($submission);
        $assessmentType = $result['assessment_type'] ?? $submission->assessment?->assessment_type;

        if ($assessmentType === 'oral_reading') {
            if (($result['word_reading_percent'] ?? null) === null) {
                return null;
            }

            return (int) round($result['word_reading_percent']);
        }

        if ((int) $submission->question_count > 0) {
            return (int) round($submission->correct_count * 100 / $submission->question_count);
        }

        if (($result['comprehension_percent'] ?? null) !== null) {
            return (int) round($result['comprehension_percent']);
        }

        return null;
    }

    public static function average(iterable $submissions): ?int
    {
        $count = 0;
        $total = 0;

        foreach ($submissions as $submission) {
            $percentage = self::percentage($submission);

            if ($percentage === null) {
                continue;
            }

            $total += $percentage;
            $count++;
        }

        return $count > 0 ? (int) round($total / $count) : null;
    }
}
