<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentProgress;
use App\Models\AssessmentSubmission;
use App\Models\User;
use App\Support\AdaptiveQuestions;
use App\Support\AssessmentCoinRewards;
use App\Support\LearningEvidence;
use App\Support\StudentLeaderboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearningRewardSafeguardsTest extends TestCase
{
    use RefreshDatabase;

    private function assessment(User $teacher, array $changes = []): Assessment
    {
        return $teacher->createdAssessments()->create(array_merge([
            'title' => 'Common skills check', 'subject' => 'literacy', 'status' => 'published',
            'target_section' => 'all', 'assessment_type' => 'silent_reading', 'quiz_type' => 'multiple_choice',
            'question_selection' => 'fixed', 'manual_questions' => [], 'leaderboard_enabled' => true,
        ], $changes));
    }

    private function submission(Assessment $assessment, User $student, int $score, array $changes = []): AssessmentSubmission
    {
        return $assessment->submissions()->create(array_merge([
            'user_id' => $student->id, 'attempt_number' => 1, 'answers' => [], 'correct_count' => $score,
            'question_count' => 100, 'points' => $score * 50, 'possible_points' => 5000, 'submitted_at' => now(),
        ], $changes));
    }

    public function test_retries_reward_only_the_increase_and_spending_does_not_reset_entitlement(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create();
        $assessment = $this->assessment($teacher);
        foreach ([40 => 10, 80 => 10, 95 => 15, 100 => 0, 30 => 0] as $score => $expected) {
            $submission = $this->submission($assessment, $student, $score);
            $this->assertSame($expected, (int) AssessmentCoinRewards::award($submission)->amount);
            $this->assertSame($expected, (int) AssessmentCoinRewards::award($submission)->amount);
        }
        $this->assertSame(35, $student->practiceCoinBalance());
        $student->practiceCoinTransactions()->create(['amount' => -25, 'description' => 'Wardrobe purchase']);
        $this->assertSame(0, (int) AssessmentCoinRewards::award($this->submission($assessment, $student, 100))->amount);
        $this->assertSame(10, $student->practiceCoinBalance());
        $this->assertSame(35, (int) AssessmentCoinRewards::award($this->submission($this->assessment($teacher), $student, 100))->amount);
    }

    public function test_missing_work_and_extra_easy_activities_cannot_inflate_common_ranking(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create(['section' => 'Magalang']);
        $first = $this->assessment($teacher);
        $this->assessment($teacher);
        $this->submission($first, $student, 50, ['points' => 500000]);
        $this->submission($first, $student, 80, ['points' => 1]);
        $this->submission($this->assessment($teacher, ['leaderboard_enabled' => false]), $student, 100);
        $this->submission($this->assessment($teacher, ['target_section' => 'section_b']), $student, 100);
        $this->submission($first, $student, 100, ['submitted_at' => null]);
        $entry = StudentLeaderboard::entries()->sole();
        $this->assertSame(40.0, $entry['ranking_score']);
        $this->assertSame(2, $entry['assigned']);
        $this->assertSame(1, $entry['completed']);
        $this->assertSame(80, $entry['accuracy']);
        $response = $this->actingAs($student)->get(route('student.leaderboard'))->assertOk()->assertSeeText('40.00%');
        if (getenv('CAPTURE_ADVISER_PAGES')) {
            file_put_contents(storage_path('app/adviser-leaderboard.html'), $response->getContent());
        }
    }

    public function test_subject_and_section_filters_share_the_correct_common_assessments(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create(['section' => 'Magalang']);
        $this->submission($this->assessment($teacher), $student, 60);
        $this->submission($this->assessment($teacher, ['subject' => 'numeracy']), $student, 90);
        $this->submission($this->assessment($teacher, ['target_section' => 'section_a']), $student, 30);
        $this->assertSame(75.0, StudentLeaderboard::entries()->sole()['ranking_score']);
        $this->assertSame(45.0, StudentLeaderboard::entries('Magalang', 'literacy')->sole()['ranking_score']);
        $this->actingAs($student)->get(route('student.leaderboard', ['scope' => 'section_a', 'subject' => 'literacy']))
            ->assertOk()->assertSeeText('45.00%');
    }

    public function test_only_the_owner_can_designate_fixed_assessments(): void
    {
        $teacher = User::factory()->teacher()->create();
        $assessment = $this->assessment($teacher, ['leaderboard_enabled' => false]);
        $this->actingAs(User::factory()->teacher()->create())->patch(route('assessments.leaderboard', $assessment), ['leaderboard_enabled' => 1])->assertForbidden();
        $this->actingAs(User::factory()->create())->patch(route('assessments.leaderboard', $assessment), ['leaderboard_enabled' => 1])->assertForbidden();
        $this->actingAs($teacher)->patch(route('assessments.leaderboard', $assessment), ['leaderboard_enabled' => 1])->assertRedirect();
        $this->assertTrue($assessment->fresh()->leaderboard_enabled);
        $page = $this->get(route('assessments.index'))->assertOk()->assertSeeText('Remove from rankings');
        if (getenv('CAPTURE_ADVISER_PAGES')) {
            file_put_contents(storage_path('app/adviser-teacher-rankings.html'), $page->getContent());
        }
        $assessment->refresh()->update(['question_selection' => 'automatic', 'leaderboard_enabled' => false]);
        $this->patch(route('assessments.leaderboard', $assessment), ['leaderboard_enabled' => 1])->assertSessionHasErrors('leaderboard_enabled');
        $this->assertFalse($assessment->fresh()->leaderboard_enabled);
    }

    public function test_progress_compares_same_assessment_and_shows_teacher_linked_follow_up(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create();
        $assessment = $this->assessment($teacher, ['subject' => 'numeracy']);
        $baseline = $this->submission($assessment, $student, 40, ['submitted_at' => now()->subDays(3)]);
        $plan = $baseline->interventionPlan()->create(['type' => 'remediation', 'status' => 'in_progress', 'notes' => 'Practice division.']);
        $followUp = $this->assessment($teacher, ['subject' => 'numeracy', 'title' => 'New division problems']);
        $plan->forceFill(['follow_up_assessment_id' => $followUp->id, 'follow_up_linked_at' => now()->subDay(), 'comparison_basis' => 'Same division skills and difficulty.'])->save();
        $this->submission($assessment, $student, 60);
        $this->submission($followUp, $student, 80);
        $history = $student->assessmentSubmissions()->with('assessment')->get();
        $row = LearningEvidence::attempts($history)->firstWhere('title', 'Common skills check');
        $this->assertSame(40, $row['baseline']);
        $this->assertSame(60, $row['latest']);
        $this->assertSame(20, $row['difference']);
        $this->assertSame(40.0, LearningEvidence::followUps($history)->sole()['comparison']['difference']);
        $this->actingAs($teacher)->get(route('students.show', $student))->assertOk()
            ->assertSeeText('Assessment Progress Evidence')->assertSeeText('Same division skills and difficulty.');
        $response = $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->assertSeeText('New division problems');
        if (getenv('CAPTURE_ADVISER_PAGES')) {
            file_put_contents(storage_path('app/adviser-student-progress.html'), $response->getContent());
        }
    }

    public function test_automatic_retake_prefers_unseen_questions_within_each_difficulty(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create();
        $questions = [];
        foreach (['frustration', 'instructional', 'independent'] as $level) {
            foreach (range(1, 12) as $number) {
                $questions[] = ['question' => $level.' '.$number, 'difficulty' => $level,
                    'answers' => ['A' => 'One', 'B' => 'Two', 'C' => 'Three', 'D' => 'Four'], 'correct_answer' => 'A'];
            }
        }
        $assessment = $this->assessment($teacher, ['question_selection' => 'automatic', 'manual_questions' => $questions, 'leaderboard_enabled' => false]);
        $first = AdaptiveQuestions::freeze(AssessmentProgress::forAttempt($assessment, $student, 1), $assessment, $student);
        $this->submission($assessment, $student, 50, ['question_snapshot' => $first->question_snapshot]);
        $second = AdaptiveQuestions::freeze(AssessmentProgress::forAttempt($assessment, $student, 2), $assessment, $student);
        $this->assertSame(8, $second->selection_context['fresh_question_count']);
        $this->assertEmpty(array_intersect(array_column($first->question_snapshot, 'question'), array_column($second->question_snapshot, 'question')));
    }

    public function test_self_recorded_oral_marks_cannot_claim_rewards_or_rank_before_teacher_review(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create();
        $assessment = $this->assessment($teacher, ['assessment_type' => 'oral_reading', 'story_description' => implode(' ', array_fill(0, 100, 'word'))]);
        $submission = $this->submission($assessment, $student, 0, [
            'correct_count' => 0, 'question_count' => 0,
            'phil_iri' => \App\Support\PhilIri::initial($assessment, 0, 0, ['word_marks' => array_fill(0, 100, 0)]),
        ]);
        $this->assertSame(100, $submission->scorePercentage());
        $this->assertNull(AssessmentCoinRewards::award($submission));
        $this->assertTrue(StudentLeaderboard::entries()->isEmpty());
        $this->actingAs($student)->patch(route('teacher.phil-iri.update', $submission), ['word_count' => 100, 'miscues' => 0])->assertForbidden();
        $this->actingAs($teacher)->patch(route('teacher.phil-iri.update', $submission), ['word_count' => 100, 'miscues' => 20, 'review_reason' => 'Confirmed the original word errors against the reading record.'])->assertSessionHasNoErrors();
        $this->assertSame(20, $student->practiceCoinBalance());
        $this->assertSame(80.0, StudentLeaderboard::entries()->sole()['ranking_score']);
        foreach ([0, 0] as $miscues) {
            $this->patch(route('teacher.phil-iri.update', $submission), ['word_count' => 100, 'miscues' => $miscues, 'review_reason' => 'Corrected the word errors after checking the observation record.'])->assertSessionHasNoErrors();
        }
        $this->assertSame(35, $student->practiceCoinBalance());
        $this->assertDatabaseCount('practice_coin_transactions', 1);
        $this->assertSame(100.0, StudentLeaderboard::entries()->sole()['ranking_score']);
    }
}
