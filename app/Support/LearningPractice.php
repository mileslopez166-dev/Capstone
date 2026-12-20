<?php

namespace App\Support;

use App\Models\AssessmentSubmission;
use App\Models\LearningItem;
use App\Models\LearningReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LearningPractice
{
    public static function available(User $student)
    {
        return LearningItem::query()->whereHas('owner', fn ($query) => $query->where('role', 'teacher')
            ->where('approval_status', 'approved'))
            ->where(function ($query) use ($student) {
                $query->where(fn ($bank) => $bank->whereNull('assessment_id')->whereHas('owner', fn ($owner) => $owner->where('section', $student->section)))
                    ->orWhereIn('assessment_id', AssessmentSubmission::where('user_id', $student->id)
                    ->whereNotNull('submitted_at')->select('assessment_id'));
            });
    }

    public static function seedCompleted(User $student): void
    {
        $submissions = AssessmentSubmission::with('assessment.teacher')->where('user_id', $student->id)
            ->whereNotNull('submitted_at')->latest('id')->get()->unique('assessment_id');
        foreach ($submissions as $submission) {
            $assessment = $submission->assessment;
            if (! $assessment || $assessment->worksheet_number || ! $assessment->teacher?->isApproved()) continue;
            foreach ($submission->questionsForReview() as $question) {
                if (! isset($question['question'], $question['answers'], $question['correct_answer'])
                    || ! isset($question['answers'][$question['correct_answer']])) continue;
                $key = hash('sha256', $assessment->id.json_encode($question));
                LearningItem::firstOrCreate(['item_key' => $key], [
                    'owner_id' => $assessment->created_by, 'assessment_id' => $assessment->id,
                    'competency_id' => $assessment->competency_id, 'subject' => $assessment->subject,
                    'question' => [...$question, 'passage' => $assessment->story_description],
                    'difficulty' => match ($question['difficulty'] ?? '') { 'frustration' => -1, 'independent' => 1, 'advanced' => 2, default => 0 },
                ]);
            }
        }
    }

    public static function responses(User $student, int $owner, string $subject): array
    {
        return DB::table('learning_review_attempts as a')->join('learning_items as i', 'i.id', '=', 'a.item_id')
            ->where('a.user_id', $student->id)->where('i.owner_id', $owner)->where('i.subject', $subject)
            ->orderByDesc('a.id')->get(['a.item_id', 'a.correct', 'i.difficulty'])->unique('item_id')
            ->map(fn ($row) => ['difficulty' => (float) $row->difficulty, 'correct' => (bool) $row->correct])->values()->all();
    }

    public static function next(User $student, string $subject): ?LearningReview
    {
        self::seedCompleted($student);
        $blocked = [];
        $items = self::available($student)->where('subject', $subject)->get()
            ->filter(function ($item) use ($student, &$blocked) {
                if (! $item->competency_id) return true;
                $blocked[$item->competency_id] ??= CurriculumMastery::blockers($student, $item->competency_id);
                return ! $blocked[$item->competency_id];
            });
        foreach ($items as $item) LearningReview::firstOrCreate(['user_id' => $student->id, 'item_id' => $item->id], ['due_at' => now()]);
        $abilities = [];
        foreach ($items->pluck('owner_id')->unique() as $owner) $abilities[$owner] = RaschMeasurement::ability(self::responses($student, $owner, $subject));

        return LearningReview::with('item')->where('user_id', $student->id)->whereIn('item_id', $items->pluck('id'))
            ->where('due_at', '<=', now())->get()->sortBy(fn ($review) => abs($review->item->difficulty - $abilities[$review->item->owner_id]))->first();
    }

    public static function answer(User $student, LearningReview $review, array $data): array
    {
        return DB::transaction(function () use ($student, $review, $data) {
            User::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $review = LearningReview::with('item')->whereKey($review->id)->lockForUpdate()->firstOrFail();
            abort_unless($review->user_id === $student->id && self::available($student)->whereKey($review->item_id)->exists(), 404);
            $old = DB::table('learning_review_attempts')->where('attempt_key', $data['attempt_key'])->first();
            if ($old) {
                abort_unless((int) $old->user_id === $student->id && (int) $old->review_id === $review->id, 409);
                return ['correct' => (bool) $old->correct, 'theta' => $old->theta_after, 'days' => $old->interval_days];
            }
            if ($review->version !== (int) $data['version'] || $review->due_at->isFuture()) {
                throw ValidationException::withMessages(['answer' => 'This item was already reviewed. Open the next practice item.']);
            }
            $item = $review->item;
            if (CurriculumMastery::blockers($student, $item->competency_id)) {
                throw ValidationException::withMessages(['answer' => 'Complete prerequisite skills before reviewing this item.']);
            }
            $question = $item->question;
            $correct = $question['correct_answer'] === $data['answer'];
            $responses = self::responses($student, $item->owner_id, $item->subject);
            $before = RaschMeasurement::ability($responses);
            $schedule = SpacedRepetition::next($review->repetitions, $review->interval_days, $review->easiness, $correct ? 4 : 1);
            $due = now()->addDays($schedule['interval_days']);
            $id = DB::table('learning_review_attempts')->insertGetId([
                'user_id' => $student->id, 'item_id' => $item->id, 'review_id' => $review->id, 'attempt_key' => $data['attempt_key'],
                'correct' => $correct, 'answer' => $data['answer'], 'theta_before' => $before, 'theta_after' => $before,
                'difficulty' => $item->difficulty, 'difficulty_source' => $item->difficulty_source,
                'interval_days' => $schedule['interval_days'], 'next_due_at' => $due, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $after = RaschMeasurement::ability(self::responses($student, $item->owner_id, $item->subject));
            DB::table('learning_review_attempts')->where('id', $id)->update(['theta_after' => $after]);
            $review->update([...$schedule, 'due_at' => $due, 'reviewed_at' => now(), 'last_correct' => $correct, 'version' => $review->version + 1]);

            return ['correct' => $correct, 'theta' => $after, 'days' => $schedule['interval_days'],
                'expected' => $question['answers'][$question['correct_answer']]];
        });
    }

    public static function calibrate(User $teacher, string $subject): array
    {
        return DB::transaction(function () use ($teacher, $subject) {
            User::whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            $rows = DB::table('learning_review_attempts as a')->join('learning_items as i', 'i.id', '=', 'a.item_id')
                ->where('i.owner_id', $teacher->id)->where('i.subject', $subject)->orderByDesc('a.id')
                ->get(['a.item_id', 'a.user_id', 'a.correct'])->unique(fn ($row) => $row->user_id.':'.$row->item_id);
            $eligible = $rows->groupBy('item_id')->filter(fn ($group) => $group->count() >= config('learning.calibration_minimum_responses_per_item')
                && $group->pluck('correct')->unique()->count() === 2)->keys();
            $rows = $rows->whereIn('item_id', $eligible);
            $people = $rows->pluck('user_id')->unique()->count();
            $evidence = ['learners' => $people, 'items' => $eligible->count(), 'responses' => $rows->count(), 'status' => 'insufficient_data',
                'method' => 'Regularized joint Rasch estimates; local practice evidence; not externally validated'];
            $connected = [];
            if ($eligible->isNotEmpty()) {
                $connected[$eligible->first()] = true;
                do {
                    $before = count($connected);
                    foreach ($rows->groupBy('user_id') as $group) {
                        if ($group->contains(fn ($row) => isset($connected[$row->item_id]))) {
                            foreach ($group as $row) $connected[$row->item_id] = true;
                        }
                    }
                } while (count($connected) > $before);
            }
            $evidence['connected_items'] = count($connected);
            if ($people >= config('learning.calibration_minimum_learners') && $eligible->count() >= config('learning.calibration_minimum_items')
                && count($connected) === $eligible->count()) {
                $estimated = RaschMeasurement::calibrate($rows->map(fn ($row) => ['person' => $row->user_id, 'item' => $row->item_id, 'correct' => $row->correct])->all());
                foreach ($estimated as $id => $difficulty) LearningItem::whereKey($id)->where('owner_id', $teacher->id)->update(['difficulty' => $difficulty, 'difficulty_source' => 'rasch_estimated']);
                $evidence['status'] = 'locally_estimated';
            }
            DB::table('learning_calibrations')->insert(['owner_id' => $teacher->id, 'subject' => $subject,
                'evidence' => json_encode($evidence), 'created_at' => now(), 'updated_at' => now()]);

            return $evidence;
        });
    }
}
