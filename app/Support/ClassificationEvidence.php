<?php

namespace App\Support;

use App\Models\AssessmentSubmission;
use App\Models\ClassificationReview;
use App\Models\MLPrediction;
use App\Models\User;
use Throwable;

class ClassificationEvidence
{
    public static function snapshot(AssessmentSubmission $submission): array
    {
        $phil = PhilIri::forSubmission($submission);
        $prediction = $submission->mlPrediction;

        return [
            'revision' => (int) $submission->classification_revision,
            'official' => [
                'subject' => $submission->assessment?->subject,
                'type' => $submission->assessment?->assessment_type,
                'level' => $submission->assessment?->subject === 'numeracy'
                    ? NumeracyProficiency::forSubmission($submission) : ($phil['level'] ?? null),
                'percentage' => AssessmentScores::percentage($submission),
                'word_reading_percent' => $phil['word_reading_percent'] ?? null,
                'comprehension_percent' => $phil['comprehension_percent'] ?? null,
                'word_count' => $phil['word_count'] ?? null,
                'miscues' => $phil['miscues'] ?? null,
                'reading_seconds' => $phil['reading_seconds'] ?? null,
                'confirmed' => AssessmentScores::isConfirmed($submission),
            ],
            'prediction' => $prediction ? [
                'id' => $prediction->id, 'model_name' => $prediction->model_name,
                'level' => $prediction->prediction, 'confidence' => $prediction->confidence_score,
                'source_revision' => $prediction->source_revision,
                'current' => $prediction->isCurrentFor($submission),
                'recorded_at' => $prediction->recorded_at?->toISOString(),
                'invalidated_at' => $prediction->invalidated_at?->toISOString(),
            ] : null,
        ];
    }

    public static function signature(array $state): string
    {
        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
    }

    public static function summary(AssessmentSubmission $submission): array
    {
        $state = self::snapshot($submission);
        $official = $state['official']['level'];
        $prediction = $state['prediction'];
        $labels = $submission->assessment?->subject === 'numeracy' ? array_keys(NumeracyProficiency::BANDS)
            : ['Independent', 'Instructional', 'Frustration'];
        $status = match (true) {
            $official === null => 'unclassified',
            $prediction === null => 'unavailable',
            ! $prediction['current'] => 'outdated',
            ! in_array($prediction['level'], $labels, true) => 'unavailable',
            $prediction['level'] === $official => 'matching',
            default => 'disagreement',
        };
        $review = $submission->latestClassificationReview;
        $reviewed = $review && hash_equals($review->context_signature, self::signature($state));
        $message = match ($status) {
            'matching' => 'The official classification and ML prediction agree.',
            'disagreement' => $reviewed ? 'Teacher reviewed this disagreement. The formula-based result remains official.'
                : 'The ML prediction differs from the official classification. Teacher review is needed.',
            'outdated' => 'The saved ML prediction is outdated. Refresh it before using its guidance.',
            'unclassified' => 'A comparable official classification is not available for this result.',
            default => 'No current ML prediction is available. Use the official assessment result.',
        };

        return ['status' => $status, 'message' => $message, 'official_level' => $official,
            'predicted_level' => $prediction['level'] ?? null, 'reviewed' => (bool) $reviewed,
            'current_prediction' => in_array($status, ['matching', 'disagreement'], true),
            'revision' => $state['revision'], 'confirmed' => $state['official']['confirmed']];
    }

    public static function record(AssessmentSubmission $submission, User $teacher, string $action, string $reason,
        array $before, ?string $requestKey = null): ClassificationReview
    {
        $after = self::snapshot($submission);

        return $submission->classificationReviews()->create([
            'reviewed_by' => $teacher->id, 'request_key' => $requestKey, 'action' => $action,
            'reason' => $reason, 'source_revision' => $after['revision'],
            'context_signature' => self::signature($after), 'before_state' => $before, 'after_state' => $after,
        ]);
    }

    public static function invalidate(AssessmentSubmission $submission): void
    {
        MLPrediction::where('assessment_submission_id', $submission->id)->update([
            'invalidated_at' => now(), 'invalidation_reason' => 'Teacher corrected the assessment evidence.',
        ]);
        $submission->unsetRelation('mlPrediction')->unsetRelation('latestClassificationReview');
    }

    public static function refreshPrediction(AssessmentSubmission $submission, User $teacher): bool
    {
        $before = self::snapshot($submission);
        try {
            $prediction = app(MLPredictionService::class)->predictForSubmission($submission);
        } catch (Throwable $exception) {
            report($exception);
            $prediction = null;
        }
        $current = $submission->fresh(['assessment', 'mlPrediction']);
        if (! $current) {
            return false;
        }
        $success = $prediction && $prediction->isCurrentFor($current)
            && $current->mlPrediction?->id === $prediction->id;
        self::record($current, $teacher, $success ? 'prediction_refreshed' : 'refresh_unavailable',
            $success ? 'Refreshed supplementary prediction using the current assessment evidence.'
                : 'A current prediction could not be obtained. The official assessment result remains authoritative.', $before);

        return (bool) $success;
    }
}
