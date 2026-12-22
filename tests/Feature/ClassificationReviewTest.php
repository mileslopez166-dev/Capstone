<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentProgress;
use App\Models\AssessmentSubmission;
use App\Models\ClassificationReview;
use App\Models\MLPrediction;
use App\Models\User;
use App\Support\AssessmentCoinRewards;
use App\Support\ClassificationEvidence;
use App\Support\MLPredictionService;
use App\Support\PhilIri;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClassificationReviewTest extends TestCase
{
    use RefreshDatabase;

    private function attempt(string $subject = 'literacy', bool $oral = false): array
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create();
        $assessment = Assessment::create(['created_by' => $teacher->id, 'title' => 'Controlled classification test',
            'subject' => $subject, 'assessment_type' => $oral ? 'oral_reading' : 'silent_reading',
            'quiz_type' => 'multiple_choice', 'delivery_method' => 'manual', 'target_section' => 'all', 'status' => 'published',
            'story_description' => implode(' ', array_fill(0, 100, 'word')), 'manual_questions' => []]);
        $profile = $oral ? PhilIri::calculate(['assessment_type' => 'oral_reading', 'word_count' => 100,
            'miscues' => null, 'marked_miscues' => 20, 'reading_seconds' => 60, 'reviewed_at' => null,
            'question_count' => 0, 'correct_count' => 0]) : null;
        $submission = AssessmentSubmission::create(['assessment_id' => $assessment->id, 'user_id' => $student->id,
            'attempt_number' => 1, 'answers' => [], 'correct_count' => $oral ? 0 : 2,
            'question_count' => $oral ? 0 : 10, 'points' => $oral ? 0 : 100,
            'possible_points' => $oral ? 0 : 500, 'phil_iri' => $profile, 'submitted_at' => now()]);
        $prediction = MLPrediction::create(['assessment_submission_id' => $submission->id, 'student_id' => $student->id,
            'model_name' => 'controlled_fixture', 'prediction' => $subject === 'numeracy' ? 'Advanced' : 'Independent',
            'confidence_score' => .91, 'input_data' => [], 'source_revision' => 0]);

        return [$teacher, $student, $submission->fresh(), $prediction];
    }

    private function reviewData(int $revision = 0): array
    {
        return ['reason' => 'Checked the recorded evidence and retained the formula-based result.',
            'request_key' => (string) Str::uuid(), 'source_revision' => $revision];
    }

    public function test_disagreement_is_explicit_and_teacher_review_keeps_the_official_result(): void
    {
        [$teacher, $student, $submission] = $this->attempt();
        $this->assertSame('disagreement', ClassificationEvidence::summary($submission)['status']);
        $url = route('teacher.classification-review.show', $submission);
        $this->actingAs($teacher)->get($url)->assertOk()->assertSeeText('Frustration')->assertSeeText('Independent')
            ->assertSeeText('Teacher review is needed')->assertSeeText('Download review evidence CSV');
        $data = $this->reviewData();
        $this->post(route('teacher.classification-review.store', $submission), $data + ['prediction' => 'Frustration'])->assertRedirect();
        $this->post(route('teacher.classification-review.store', $submission), $data)->assertRedirect();
        $this->assertDatabaseCount('classification_reviews', 1);
        $this->assertTrue(ClassificationEvidence::summary($submission->fresh())['reviewed']);
        $this->assertSame('Frustration', PhilIri::forSubmission($submission->fresh())['level']);
        $this->assertSame('Independent', $submission->fresh()->mlPrediction->prediction);
        $this->assertSame(100, $submission->fresh()->points);
        $this->assertSame(0, $student->practiceCoinBalance());
    }

    public function test_numeracy_review_keeps_the_project_score_band(): void
    {
        [$teacher, , $submission] = $this->attempt('numeracy');
        $this->actingAs($teacher)->post(route('teacher.classification-review.store', $submission), $this->reviewData())->assertRedirect();
        $comparison = ClassificationEvidence::summary($submission->fresh());
        $this->assertSame('Beginning', $comparison['official_level']);
        $this->assertSame('Advanced', $comparison['predicted_level']);
        $this->assertTrue($comparison['reviewed']);
    }

    public function test_other_teachers_students_and_unapproved_teachers_cannot_review_or_export(): void
    {
        [$teacher, $student, $submission] = $this->attempt();
        foreach ([$student, User::factory()->teacher()->create(), User::factory()->teacher()->create(['approval_status' => 'pending'])] as $actor) {
            $expected = $actor->isTeacher() && $actor->isApproved() ? 404 : 403;
            $this->actingAs($actor)->get(route('teacher.classification-review.show', $submission))->assertStatus($expected);
            $this->get(route('teacher.classification-review.export', $submission))->assertStatus($expected);
            $this->post(route('teacher.classification-review.store', $submission), $this->reviewData())->assertStatus($expected);
            $this->post(route('teacher.classification-review.refresh', $submission), ['source_revision' => 0])->assertStatus($expected);
            $this->get(route('teacher.assessment-evidence.export', $submission->assessment_id))->assertStatus($expected);
        }
        $this->assertDatabaseCount('classification_reviews', 0);
    }

    public function test_a_reason_is_required_and_a_form_for_an_old_revision_is_rejected(): void
    {
        [$teacher, , $submission] = $this->attempt();
        $this->actingAs($teacher)->postJson(route('teacher.classification-review.store', $submission),
            array_merge($this->reviewData(), ['reason' => '']))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $submission->update(['classification_revision' => 1]);
        $this->postJson(route('teacher.classification-review.store', $submission), $this->reviewData())->assertConflict();
        $this->assertDatabaseCount('classification_reviews', 0);
    }

    public function test_oral_correction_invalidates_previous_prediction_when_ml_is_unavailable(): void
    {
        [$teacher, , $submission, $old] = $this->attempt(oral: true);
        config(['ml.enabled' => false]);
        $this->actingAs($teacher)->patch(route('teacher.phil-iri.update', $submission),
            ['word_count' => 100, 'miscues' => 3, 'reading_seconds' => 60, 'review_reason' => 'Rechecked the passage and corrected the counted miscues.'])
            ->assertSessionHasNoErrors();
        $current = $submission->fresh();
        $this->assertSame(1, $current->classification_revision);
        $this->assertSame('Independent', PhilIri::forSubmission($current)['level']);
        $this->assertNotNull($old->fresh()->invalidated_at);
        $this->assertSame('outdated', ClassificationEvidence::summary($current)['status']);
        $audit = $current->classificationReviews()->where('action', 'oral_correction')->firstOrFail();
        $this->assertSame('Frustration', $audit->before_state['official']['level']);
        $this->assertSame('Independent', $audit->after_state['official']['level']);
        $this->assertSame($teacher->id, $audit->reviewed_by);
        $this->assertFalse($audit->after_state['prediction']['current']);
        $this->actingAs($teacher)->get(route('teacher.classification-review.show', $submission))->assertOk()->assertSeeText('outdated');
    }

    public function test_teacher_correction_refreshes_model_inputs_and_does_not_force_agreement(): void
    {
        [$teacher, , $submission] = $this->attempt(oral: true);
        config(['ml.enabled' => true, 'ml.endpoint' => 'http://ml.test', 'ml.api_token' => 'test-service-key']);
        Http::fake(['http://ml.test/predict' => Http::response(['prediction' => 'Instructional', 'confidence' => .8, 'model_name' => 'controlled_fixture'])]);
        $this->actingAs($teacher)->patch(route('teacher.phil-iri.update', $submission),
            ['word_count' => 100, 'miscues' => 3, 'review_reason' => 'Rechecked the word errors using the recorded observations.'])->assertSessionHasNoErrors();
        $current = $submission->fresh();
        $this->assertSame(1, $current->mlPrediction->source_revision);
        $this->assertSame(97, (int) $current->mlPrediction->input_data['reading_score']);
        $this->assertNull($current->mlPrediction->input_data['comprehension_score']);
        $this->assertNull($current->mlPrediction->invalidated_at);
        $this->assertSame('disagreement', ClassificationEvidence::summary($current)['status']);
        $this->assertSame('Independent', PhilIri::forSubmission($current)['level']);
        $this->assertDatabaseHas('classification_reviews', ['assessment_submission_id' => $submission->id, 'action' => 'prediction_refreshed']);
    }

    public function test_duplicate_correction_request_is_applied_once(): void
    {
        [$teacher, , $submission] = $this->attempt(oral: true);
        $data = ['word_count' => 100, 'miscues' => 3, 'review_reason' => 'Confirmed the corrected miscue count against the passage.',
            'request_key' => (string) Str::uuid(), 'source_revision' => 0];
        $this->actingAs($teacher)->patch(route('teacher.phil-iri.update', $submission), $data)->assertSessionHasNoErrors();
        $this->patch(route('teacher.phil-iri.update', $submission), $data)->assertSessionHasNoErrors();
        $this->assertSame(1, $submission->fresh()->classification_revision);
        $this->assertSame(1, ClassificationReview::where('action', 'oral_correction')->count());
        $this->assertSame(1, $submission->coinReward()->count());
    }

    public function test_slow_prediction_for_old_revision_is_discarded(): void
    {
        [, , $submission, $old] = $this->attempt(oral: true);
        config(['ml.enabled' => true, 'ml.endpoint' => 'http://ml.test', 'ml.api_token' => 'test-service-key']);
        Http::fake(['http://ml.test/predict' => function () use ($submission) {
            DB::table('assessment_submissions')->where('id', $submission->id)->update(['classification_revision' => 1]);

            return Http::response(['prediction' => 'Independent', 'model_name' => 'late_response']);
        }]);
        $this->assertNull(app(MLPredictionService::class)->predictForSubmission($submission));
        $this->assertDatabaseMissing('ml_predictions', ['model_name' => 'late_response']);
        $this->assertFalse($old->isCurrentFor($submission->fresh()));
    }

    public function test_old_untracked_predictions_require_refresh_and_a_new_model_requires_new_review(): void
    {
        [$teacher, , $submission, $prediction] = $this->attempt();
        $prediction->update(['source_revision' => null]);
        $this->assertSame('outdated', ClassificationEvidence::summary($submission->fresh())['status']);
        $prediction->update(['source_revision' => 0]);
        $this->actingAs($teacher)->post(route('teacher.classification-review.store', $submission), $this->reviewData())->assertRedirect();
        $this->assertTrue(ClassificationEvidence::summary($submission->fresh())['reviewed']);
        $prediction->update(['prediction' => 'Instructional', 'recorded_at' => now()->addSecond()]);
        $this->assertFalse(ClassificationEvidence::summary($submission->fresh())['reviewed']);
    }

    public function test_csv_evidence_uses_record_ids_and_escapes_spreadsheet_formulas(): void
    {
        [$teacher, $student, $submission] = $this->attempt();
        $this->actingAs($teacher)->post(route('teacher.classification-review.store', $submission),
            array_merge($this->reviewData(), ['reason' => '=TEST("controlled spreadsheet example")']))->assertRedirect();
        $response = $this->get(route('teacher.classification-review.export', $submission))->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('student_record_id', $csv);
        $this->assertStringContainsString("'=TEST", $csv);
        $this->assertStringNotContainsString($student->email, $csv);
        $this->assertStringNotContainsString($teacher->email, $csv);
        $this->assertStringNotContainsString('input_data', $csv);
    }

    public function test_attempt_export_provides_counts_without_answer_text_or_names(): void
    {
        [$teacher, $student, $submission] = $this->attempt();
        $progress = AssessmentProgress::forAttempt($submission->assessment, $student, 1);
        $progress->update(['submission_id' => $submission->id, 'revision' => 42,
            'state' => ['answers' => ['A', 'B'], 'reading_seconds' => 12, 'timer_status' => 'finished', 'question_deadline_ms' => 1000000000000]]);
        AssessmentCoinRewards::award($submission);
        AssessmentCoinRewards::award($submission);
        $response = $this->actingAs($teacher)->get(route('teacher.assessment-evidence.export',
            ['assessment' => $submission->assessment_id, 'student_id' => $student->id]))->assertOk();
        $csv = $response->streamedContent();
        $lines = array_map('str_getcsv', explode("\n", trim($csv)));
        $row = array_combine($lines[0], $lines[1]);
        $this->assertSame('42', $row['revision']);
        $this->assertSame('2', $row['answered_item_count']);
        $this->assertSame('1', $row['result_rows_for_attempt']);
        $this->assertSame('1', $row['reward_rows_for_result']);
        $this->assertSame('10', $row['reward_coins_for_result']);
        $this->assertStringNotContainsString($student->email, $csv);
        $this->assertStringNotContainsString($student->name, $csv);
    }
}
