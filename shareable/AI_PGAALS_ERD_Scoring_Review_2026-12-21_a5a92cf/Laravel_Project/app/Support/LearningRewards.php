<?php

namespace App\Support;

use App\Models\AssessmentSubmission;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LearningRewards
{
    public static function summary(User $student): array
    {
        DB::transaction(function () use ($student): void {
            User::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $submissions = AssessmentSubmission::with('assessment')->where('user_id', $student->id)
                ->whereNotNull('submitted_at')->orderBy('submitted_at')->orderBy('id')->get();
            foreach ($submissions as $submission) {
                if (! AssessmentScores::isConfirmed($submission)) continue;
                $oral = $submission->assessment?->assessment_type === 'oral_reading';
                $score = $submission->question_count > 0 ? $submission->correct_count * 100 / $submission->question_count : null;
                $eligible = $oral ? (PhilIri::forSubmission($submission)['word_reading_level'] ?? null) === 'Independent'
                    : $submission->question_count >= 5 && $score >= 80;
                if (! $eligible) continue;
                if (DB::table('learning_rewards')->where('user_id', $student->id)->where('assessment_id', $submission->assessment_id)->exists()) continue;
                $date = $submission->submitted_at->copy()->timezone(config('learning.timezone'))->toDateString();
                $days = DB::table('learning_rewards')->where('user_id', $student->id)->where('earned_on', '<=', $date)
                    ->pluck('earned_on')->push($date)->unique()->all();
                $streak = self::streak($days, $date);
                $multiplier = min(2, 1 + max(0, $streak - 1) * .1);
                DB::table('learning_rewards')->insert([
                    'user_id' => $student->id, 'assessment_id' => $submission->assessment_id, 'submission_id' => $submission->id,
                    'points' => (int) round(10 * $multiplier), 'multiplier' => $multiplier, 'earned_on' => $date,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        $rewards = DB::table('learning_rewards')->where('user_id', $student->id)->get();
        $today = now(config('learning.timezone'))->toDateString();
        $days = $rewards->pluck('earned_on')->unique()->all();
        $streak = max(self::streak($days, $today), self::streak($days, Carbon::parse($today)->subDay()->toDateString()));
        $longest = collect($days)->map(fn ($day) => self::streak($days, $day))->max() ?? 0;
        $reviews = DB::table('learning_review_attempts')->where('user_id', $student->id)->distinct()->count('item_id');
        $badges = [
            ['label' => 'First successful assessment', 'unlocked' => $rewards->count() >= 1, 'rule' => 'One eligible assessment'],
            ['label' => 'Steady learner', 'unlocked' => $longest >= 3, 'rule' => 'Three consecutive days with eligible assessments'],
            ['label' => 'Practice explorer', 'unlocked' => $reviews >= 5, 'rule' => 'Review five different items'],
            ['label' => 'Mastery builder', 'unlocked' => $rewards->count() >= 5, 'rule' => 'Five different eligible assessments'],
        ];

        return ['points' => (int) $rewards->sum('points'), 'streak' => $streak, 'badges' => $badges, 'completed' => $rewards->count()];
    }

    public static function streak(array $dates, string $endingOn): int
    {
        $days = array_fill_keys($dates, true);
        $date = Carbon::parse($endingOn);
        $length = 0;
        while (isset($days[$date->toDateString()])) { $length++; $date->subDay(); }

        return $length;
    }
}
