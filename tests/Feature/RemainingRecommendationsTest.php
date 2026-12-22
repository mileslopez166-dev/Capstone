<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentProgress;
use App\Models\AssessmentSubmission;
use App\Models\LearningItem;
use App\Models\LearningReview;
use App\Models\User;
use App\Models\WorksheetAttempt;
use App\Support\AssessmentCoinRewards;
use App\Support\CurriculumMastery;
use App\Support\LearningPractice;
use App\Support\LearningRewards;
use App\Support\NumeracyProficiency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RemainingRecommendationsTest extends TestCase
{
    use RefreshDatabase;

    public static function subjects(): array
    {
        return [['literacy'], ['numeracy']];
    }

    private function item(User $teacher, string $subject): LearningItem
    {
        return LearningItem::create(['owner_id' => $teacher->id, 'item_key' => hash('sha256', Str::uuid()),
            'subject' => $subject, 'difficulty' => 0, 'difficulty_source' => 'provisional_band',
            'question' => ['question' => '[TEST] Select the correct sample answer.',
                'answers' => ['A' => 'Correct sample', 'B' => 'Other sample'], 'correct_answer' => 'A']]);
    }

    #[DataProvider('subjects')]
    public function test_both_practice_subjects_use_sm2_without_creating_assessment_exp_or_coins(string $subject): void
    {
        $teacher = User::factory()->teacher()->create(['name' => '[TEST] Practice Teacher', 'section' => 'Magalang']);
        $student = User::factory()->create(['name' => '[TEST] Practice Learner', 'section' => 'Magalang']);
        $item = $this->item($teacher, $subject);
        $review = LearningReview::create(['user_id' => $student->id, 'item_id' => $item->id, 'due_at' => now()]);
        foreach (['A', 'A', 'A', 'B'] as $index => $answer) {
            $review = $review->fresh();
            $this->travelTo($review->due_at->copy()->addSecond());
            $payload = ['answer' => $answer, 'version' => $review->version, 'attempt_key' => (string) Str::uuid()];
            $result = LearningPractice::answer($student, $review, $payload);
            $this->assertSame([1, 6, 15, 1][$index], $result['days']);
            $this->assertSame([1, 2, 3, 0][$index], $review->fresh()->repetitions);
            $this->assertSame($result['days'], LearningPractice::answer($student, $review->fresh(), $payload)['days']);
            $this->assertDatabaseCount('learning_review_attempts', $index + 1);
        }
        $this->assertDatabaseCount('assessment_submissions', 0);
        $this->assertDatabaseCount('practice_coin_transactions', 0);
        $this->assertDatabaseCount('learning_rewards', 0);
        $this->assertSame(0, (int) $student->assessmentSubmissions()->sum('points'));
    }

    #[DataProvider('subjects')]
    public function test_calibration_boundary_is_nineteen_then_twenty_connected_learners(string $subject): void
    {
        $teacher = User::factory()->teacher()->create(['name' => '[TEST] Calibration Teacher', 'section' => 'Magalang']);
        $items = collect(range(1, 5))->map(fn () => $this->item($teacher, $subject));
        foreach (range(1, 20) as $person) {
            $student = User::factory()->create(['name' => '[TEST] Calibration Person '.$person, 'section' => 'Magalang']);
            foreach ($items as $index => $item) {
                $review = LearningReview::create(['user_id' => $student->id, 'item_id' => $item->id, 'due_at' => now()]);
                LearningPractice::answer($student, $review, ['answer' => $person <= 18 - 3*$index ? 'A' : 'B',
                    'version' => 0, 'attempt_key' => (string) Str::uuid()]);
            }
            if ($person === 19) {
                $before = LearningPractice::calibrate($teacher, $subject);
                $this->assertSame('insufficient_data', $before['status']);
                $this->assertSame(19, $before['learners']);
                $this->assertSame(95, $before['responses']);
                $this->assertSame(5, $before['connected_items']);
                $this->assertSame(['provisional_band'], $items->map(fn ($item) => $item->fresh()->difficulty_source)->unique()->values()->all());
            }
        }
        $after = LearningPractice::calibrate($teacher, $subject);
        $this->assertSame('locally_estimated', $after['status']);
        $this->assertSame(20, $after['learners']);
        $this->assertSame(100, $after['responses']);
        $this->assertSame(5, $after['items']);
        $this->assertSame(['rasch_estimated'], $items->map(fn ($item) => $item->fresh()->difficulty_source)->unique()->values()->all());
        $this->assertDatabaseCount('assessment_submissions', 0);
    }

    #[DataProvider('subjects')]
    public function test_mastery_requires_unrounded_eighty_percent_and_five_items_in_both_subjects(string $subject): void
    {
        $teacher = User::factory()->teacher()->create(['name' => '[TEST] Mastery Teacher']);
        $student = User::factory()->create(['name' => '[TEST] Mastery Learner']);
        $foundation = CurriculumMastery::save($teacher, ['code' => 'BASE', 'title' => '[TEST] Foundation', 'subject' => $subject, 'prerequisites' => []]);
        $advanced = CurriculumMastery::save($teacher, ['code' => 'NEXT', 'title' => '[TEST] Next skill', 'subject' => $subject, 'prerequisites' => [$foundation->id]]);
        $questions = array_map(fn ($i) => ['question' => '[TEST] Distinct item '.$i,
            'answers' => ['A' => 'Sample answer', 'B' => 'Other answer'], 'correct_answer' => 'A'], range(1, 100));
        $assessment = Assessment::create(['created_by' => $teacher->id, 'title' => '[TEST] Mastery boundary', 'subject' => $subject,
            'assessment_type' => $subject === 'literacy' ? 'silent_reading' : 'worksheet', 'quiz_type' => 'multiple_choice',
            'delivery_method' => 'manual', 'target_section' => 'all', 'status' => 'published',
            'competency_id' => $foundation->id, 'manual_questions' => $questions]);
        foreach ([[79, 100, false], [4, 4, false], [4, 5, true]] as $index => [$correct, $count, $mastered]) {
            $this->travel(1)->seconds();
            AssessmentSubmission::create(['assessment_id' => $assessment->id, 'user_id' => $student->id, 'attempt_number' => $index + 1,
                'answers' => array_fill(0, $count, 'A'), 'question_snapshot' => array_slice($questions, 0, $count),
                'correct_count' => $correct, 'question_count' => $count, 'points' => $correct * 50,
                'possible_points' => $count * 50, 'submitted_at' => now()]);
            $this->assertSame($mastered, (bool) CurriculumMastery::evidence($student, $foundation)['mastered']);
            $this->assertSame($mastered, CurriculumMastery::blockers($student, $advanced->id) === []);
        }
    }

    public function test_reviewed_numeracy_worksheet_does_not_support_a_second_grade_or_duplicate_reward(): void
    {
        $teacher = User::factory()->teacher()->create(['name' => '[TEST] Grade Teacher']);
        $student = User::factory()->create(['name' => '[TEST] Grade Learner']);
        $assessment = Assessment::create(['created_by' => $teacher->id, 'title' => '[TEST] Reviewed worksheet', 'subject' => 'numeracy',
            'assessment_type' => 'worksheet', 'quiz_type' => 'worksheet', 'delivery_method' => 'manual', 'worksheet_number' => 1,
            'target_section' => 'all', 'status' => 'published', 'manual_questions' => []]);
        $progress = AssessmentProgress::forAttempt($assessment, $student, 1);
        $submission = AssessmentSubmission::create(['assessment_id' => $assessment->id, 'user_id' => $student->id,
            'attempt_number' => 1, 'answers' => [], 'correct_count' => 4, 'question_count' => 5,
            'points' => 200, 'possible_points' => 250, 'submitted_at' => now()]);
        $progress->update(['submission_id' => $submission->id]);
        $attempt = WorksheetAttempt::create(['assessment_id' => $assessment->id, 'user_id' => $student->id, 'progress_id' => $progress->id,
            'pages' => [], 'score' => 4, 'total' => 5, 'reviewed_at' => now(), 'feedback' => '[TEST] Initial grading']);
        AssessmentCoinRewards::award($submission);
        $coins = $student->practiceCoinBalance();
        $this->actingAs($teacher)->post(route('worksheets.grade', $attempt), ['score' => 5, 'feedback' => '[TEST] Attempted different grade'])
            ->assertRedirect()->assertSessionHas('status', 'This worksheet has already been graded. The saved score was not changed.');
        $this->assertSame(4, $attempt->fresh()->score);
        $this->assertSame(4, $submission->fresh()->correct_count);
        $this->assertSame('Proficient', NumeracyProficiency::forSubmission($submission->fresh()));
        $this->assertSame($coins, $student->practiceCoinBalance());
        $this->assertDatabaseCount('assessment_submissions', 1);
        $this->assertDatabaseCount('practice_coin_transactions', 1);
    }

    public function test_badges_unlock_at_distinct_item_assessment_and_day_milestones_without_repeat_inflation(): void
    {
        $teacher = User::factory()->teacher()->create(['name' => '[TEST] Milestone Teacher', 'section' => 'Magalang']);
        $student = User::factory()->create(['name' => '[TEST] Milestone Learner', 'section' => 'Magalang']);
        $this->assertSame([false, false, false, false], array_column(LearningRewards::summary($student)['badges'], 'unlocked'));
        foreach (range(1, 5) as $index) {
            $item = $this->item($teacher, 'numeracy');
            $review = LearningReview::create(['user_id' => $student->id, 'item_id' => $item->id, 'due_at' => now()]);
            $data = ['answer' => 'A', 'version' => 0, 'attempt_key' => (string) Str::uuid()];
            LearningPractice::answer($student, $review, $data);
            LearningPractice::answer($student, $review->fresh(), $data);
            $summary = LearningRewards::summary($student);
            $this->assertSame($index === 5, $summary['badges'][2]['unlocked']);
            $this->assertSame(0, $summary['completed']);
        }
        $start = now()->startOfDay()->subDays(2);
        foreach (range(0, 4) as $index) {
            $this->travelTo($start->copy()->addDays(min($index, 2)));
            $assessment = Assessment::create(['created_by' => $teacher->id, 'title' => '[TEST] Milestone '.$index,
                'subject' => 'numeracy', 'assessment_type' => 'worksheet', 'quiz_type' => 'multiple_choice',
                'delivery_method' => 'manual', 'target_section' => 'all', 'status' => 'published', 'manual_questions' => []]);
            foreach ([1, 2] as $attempt) {
                AssessmentSubmission::create(['assessment_id' => $assessment->id, 'user_id' => $student->id,
                    'attempt_number' => $attempt, 'answers' => array_fill(0, 5, 'A'), 'correct_count' => 4,
                    'question_count' => 5, 'points' => 200, 'possible_points' => 250, 'submitted_at' => now()]);
            }
            $summary = LearningRewards::summary($student);
            $this->assertSame($index + 1, $summary['completed']);
            $this->assertTrue($summary['badges'][0]['unlocked']);
            $this->assertSame($index >= 2, $summary['badges'][1]['unlocked']);
            $this->assertSame($index === 4, $summary['badges'][3]['unlocked']);
            $this->assertSame($summary, LearningRewards::summary($student));
        }
        $this->assertSame([true, true, true, true], array_column($summary['badges'], 'unlocked'));
        $this->assertSame(3, $summary['streak']);
        $this->assertSame(57, $summary['points']);
        $this->assertDatabaseCount('learning_rewards', 5);
        $this->assertSame(0, $student->practiceCoinBalance());
    }
}
