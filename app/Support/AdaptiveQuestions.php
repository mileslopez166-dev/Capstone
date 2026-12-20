<?php

namespace App\Support;

use App\Models\Assessment;
use App\Models\AssessmentProgress;
use App\Models\AssessmentSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdaptiveQuestions
{
    public const LABELS = ['frustration' => 'Easier', 'instructional' => 'Moderate', 'independent' => 'Challenging', 'advanced' => 'Enrichment'];

    public const MIXES = [
        'balanced' => ['frustration' => 3, 'instructional' => 3, 'independent' => 2],
        'support' => ['frustration' => 5, 'instructional' => 2, 'independent' => 1],
        'developing' => ['frustration' => 2, 'instructional' => 4, 'independent' => 2],
        'challenge' => ['frustration' => 1, 'instructional' => 2, 'independent' => 5],
    ];

    public static function validateBank(array $questions): void
    {
        $counts = array_count_values(array_column($questions, 'difficulty'));
        foreach (['frustration', 'instructional', 'independent'] as $level) {
            if (($counts[$level] ?? 0) < 5) {
                throw ValidationException::withMessages(['question_selection' => 'Automatic selection needs at least 5 easier, 5 moderate, and 5 challenging questions. Use a full story bank or choose a fixed set.']);
            }
        }
    }

    public static function preferredDifficulty(string $plan): string
    {
        return match ($plan) {
            'support' => 'frustration',
            'challenge' => 'independent',
            default => 'instructional',
        };
    }

    public static function freeze(AssessmentProgress $progress, Assessment $assessment, User $student): AssessmentProgress
    {
        if ($assessment->worksheet_number || $progress->question_snapshot !== null) {
            return $progress;
        }

        return DB::transaction(function () use ($progress, $assessment, $student) {
            $locked = AssessmentProgress::whereKey($progress->id)->lockForUpdate()->firstOrFail();
            if ($locked->question_snapshot !== null) {
                return $locked;
            }
            $questions = array_values($assessment->manual_questions ?? []);
            $context = ['version' => 'rules-v1', 'mode' => 'fixed'];
            if ($assessment->question_selection === 'automatic' && $assessment->assessment_type !== 'oral_reading') {
                self::validateBank($questions);
                $context = self::placement($assessment, $student);
                // Keep the selected bank stable for scoring, then adapt the order
                // through that bank after every answer in the game.
                $context['question_flow'] = 'realtime_difficulty';
                $context['adaptation_rule'] = 'correct_harder_incorrect_easier';
                $selected = [];
                $seenQuestions = AssessmentSubmission::where('user_id', $student->id)
                    ->where('assessment_id', $assessment->id)->whereNotNull('submitted_at')->get()
                    ->flatMap(fn ($submission) => $submission->questionsForReview())
                    ->map(fn ($question) => self::fingerprint($question))->flip();
                foreach (self::MIXES[$context['plan']] as $level => $amount) {
                    $pool = collect($questions)->map(fn ($question, $index) => $question + ['bank_index' => $index])
                        ->where('difficulty', $level)
                        ->sortBy(fn ($question) => ($seenQuestions->has(self::fingerprint($question)) ? '1' : '0')
                            .hash('sha256', $locked->attempt_key.':'.$question['bank_index']))
                        ->take($amount)->values()->all();
                    $selected[$level] = $pool;
                }
                // Interleave bands, starting with an easier item, rather than bunching hard items together.
                $questions = [];
                while (array_filter($selected)) {
                    foreach (array_keys($selected) as $level) {
                        if ($selected[$level]) {
                            $questions[] = array_shift($selected[$level]);
                        }
                    }
                }
                $context['fresh_question_count'] = collect($questions)->reject(fn ($question) => $seenQuestions->has(self::fingerprint($question)))->count();
            }
            $locked->forceFill(['question_snapshot' => $questions, 'selection_context' => $context])->save();

            return $locked;
        });
    }

    private static function fingerprint(array $question): string
    {
        return hash('sha256', json_encode([$question['question'] ?? '', $question['answers'] ?? []]));
    }

    public static function placement(Assessment $assessment, User $student, ?array $submissionIds = null): array
    {
        $bands = array_fill_keys(['frustration', 'instructional', 'independent'], ['correct' => 0, 'total' => 0]);
        $overall = ['correct' => 0, 'total' => 0, 'percentage' => null];
        // Build one subject-wide learner profile. The latest retake of each assessment counts once.
        $history = AssessmentSubmission::where('user_id', $student->id)
            ->when($submissionIds !== null, fn ($query) => $query->whereIn('id', $submissionIds))
            ->whereHas('assessment', fn ($query) => $query->where('subject', $assessment->subject))
            ->where('question_count', '>', 0)->orderByDesc('submitted_at')->orderByDesc('id')->get()
            ->unique('assessment_id');
        $used = 0;
        foreach ($history as $submission) {
            $questionCount = max(0, (int) $submission->question_count);
            $correctCount = max(0, min($questionCount, (int) $submission->correct_count));
            if ($questionCount === 0) {
                continue;
            }

            $overall['total'] += $questionCount;
            $overall['correct'] += $correctCount;
            $used++;
            foreach ($submission->question_snapshot ?? [] as $index => $question) {
                $level = $question['difficulty'] ?? null;
                if (! isset($bands[$level]) || ! isset($submission->answers[$index])) {
                    continue;
                }
                $bands[$level]['total']++;
                $bands[$level]['correct'] += (int) ($submission->answers[$index] === ($question['correct_answer'] ?? null));
            }
        }

        $hard = $bands['independent'];
        $plan = 'balanced';
        // Overall performance chooses the path; harder-item evidence guards challenge placement.
        if ($overall['total'] > 0) {
            $rate = $overall['correct'] / $overall['total'];
            $overall['percentage'] = (int) round($rate * 100);
            if ($rate < .6) {
                $plan = 'support';
            } elseif ($rate < .8) {
                $plan = 'developing';
            } else {
                $plan = $hard['total'] >= 2 && $hard['correct'] / $hard['total'] >= .75
                    ? 'challenge'
                    : 'developing';
            }
        }

        return [
            'version' => 'rules-v2', 'mode' => 'automatic', 'plan' => $plan,
            'provisional' => true, 'evidence_assessments' => $used, 'overall' => $overall, 'bands' => $bands,
            'mix' => self::MIXES[$plan],
        ];
    }
}
