<?php

namespace App\Support;

use App\Models\Assessment;
use App\Models\AssessmentSubmission;
use App\Models\User;
use Illuminate\Support\Collection;

class StudentLeaderboard
{
    public static function assessments(?string $section = null, ?string $subject = null): Collection
    {
        $target = SectionCatalog::targetKeyForLabel($section);

        return Assessment::where('leaderboard_enabled', true)
            ->where(fn ($query) => $query->whereNull('question_selection')->orWhere('question_selection', '!=', 'automatic'))
            ->where(fn ($query) => $query->where('status', 'published')->orWhereHas('submissions'))
            ->where(fn ($query) => $query->where('target_section', 'all')->orWhereNull('target_section')
                ->when($target !== null, fn ($query) => $query->orWhere('target_section', $target)))
            ->when($subject !== null, fn ($query) => $query->where('subject', $subject))
            ->orderBy('title')->get();
    }

    public static function entries(?string $section = null, ?string $subject = null): Collection
    {
        $assessments = self::assessments($section, $subject);
        if ($assessments->isEmpty()) {
            return collect();
        }
        $students = User::query()
            ->where('role', 'student')
            ->where('approval_status', 'approved')
            ->when($section !== null, fn ($query) => $query->where('section', $section))
            ->orderBy('name')
            ->get();

        $submissions = AssessmentSubmission::query()
            ->with('assessment')
            ->whereIn('user_id', $students->pluck('id'))
            ->whereIn('assessment_id', $assessments->pluck('id'))
            ->whereNotNull('submitted_at')
            ->orderBy('id')
            ->get()
            ->groupBy('user_id');

        return $students
            ->map(function (User $student) use ($submissions, $assessments): array {
                // Compare percentages, not raw point totals or activity length.
                $bestAttempts = $submissions->get($student->id, collect())
                    ->filter(fn ($submission) => AssessmentScores::isConfirmed($submission))
                    ->sortByDesc(fn ($submission) => AssessmentScores::percentage($submission))
                    ->unique('assessment_id');
                $points = $bestAttempts->sum(fn ($submission) => AssessmentScores::percentage($submission));

                return [
                    'student' => $student,
                    'points' => (int) $points,
                    // Missing designated activities contribute zero, so skipping harder work cannot improve rank.
                    'ranking_score' => round($points / $assessments->count(), 2),
                    'assigned' => $assessments->count(),
                    'completed' => $bestAttempts->count(),
                    'accuracy' => AssessmentScores::average($bestAttempts),
                ];
            })
            ->filter(fn (array $entry): bool => $entry['completed'] > 0)
            ->sortBy([
                ['ranking_score', 'desc'],
                ['completed', 'desc'],
                fn (array $entry): string => $entry['student']->name,
            ])
            ->values()
            ->map(function (array $entry, int $index): array {
                $entry['rank'] = $index + 1;

                return $entry;
            });
    }
}
