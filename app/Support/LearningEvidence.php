<?php

namespace App\Support;

use App\Models\InterventionPlan;
use Illuminate\Support\Collection;

class LearningEvidence
{
    public static function attempts(iterable $submissions): Collection
    {
        return collect($submissions)->filter(fn ($submission) => $submission->submitted_at
            && $submission->assessment && AssessmentScores::percentage($submission) !== null)
            ->sortBy(fn ($submission) => [$submission->submitted_at->getTimestamp(), $submission->id])
            ->groupBy('assessment_id')->map(function ($attempts): array {
                $baseline = $attempts->first();
                $latest = $attempts->last();
                $before = AssessmentScores::percentage($baseline);
                $after = AssessmentScores::percentage($latest);

                return [
                    'title' => $baseline->assessment->title,
                    'subject' => ucfirst($baseline->assessment->subject),
                    'measure' => $baseline->assessment->assessment_type === 'oral_reading' ? 'Word reading (WRP)' : 'Correct answers',
                    'baseline' => $before, 'latest' => $after,
                    'difference' => $attempts->count() > 1 ? $after - $before : null,
                    'attempts' => $attempts->count(),
                    'confirmed' => AssessmentScores::isConfirmed($baseline) && AssessmentScores::isConfirmed($latest),
                    'latest_submission' => $latest,
                ];
            })->sortByDesc(fn ($row) => $row['latest_submission']->submitted_at)->values();
    }

    public static function followUps(iterable $submissions): Collection
    {
        $baselines = collect($submissions)->keyBy('id');

        return InterventionPlan::whereIn('assessment_submission_id', $baselines->keys())
            ->whereNotNull('follow_up_assessment_id')
            ->with(['followUpSubmission.assessment', 'followUpAssessment'])->latest()->get()
            ->map(fn ($plan) => [
                'title' => $plan->followUpAssessment?->title ?? 'Follow-up assessment',
                'baseline_title' => $baselines[$plan->assessment_submission_id]->assessment?->title,
                'comparison' => InterventionFollowUp::comparison($plan, $baselines[$plan->assessment_submission_id]),
                'status' => InterventionFollowUp::status($plan)['label'],
                'source_submission_id' => $plan->assessment_submission_id,
                'comparison_basis' => $plan->comparison_basis,
            ]);
    }
}
