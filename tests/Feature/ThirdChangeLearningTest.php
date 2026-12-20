<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentSubmission;
use App\Models\LearningCompetency;
use App\Models\LearningItem;
use App\Models\LearningReview;
use App\Models\StudentEnrollment;
use App\Models\StudentIdentity;
use App\Models\User;
use App\Support\CurriculumMastery;
use App\Support\LearningPractice;
use App\Support\LearningRewards;
use App\Support\PhilIri;
use App\Support\StudentPrivacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ThirdChangeLearningTest extends TestCase
{
    use RefreshDatabase;

    private function teacher(): User { return User::factory()->teacher()->create(['section' => 'Magalang']); }
    private function student(): User { return User::factory()->create(['name' => 'Private Example Learner', 'section' => 'Magalang', 'student_number' => 'S-'.Str::upper(Str::random(8))]); }
    private function question(string $text = 'What is 2 + 2?'): array
    {
        return ['question' => $text, 'answers' => ['A' => '4', 'B' => '3', 'C' => '5', 'D' => '6'], 'correct_answer' => 'A'];
    }
    private function item(User $teacher, array $extra = []): LearningItem
    {
        return LearningItem::create([...['owner_id' => $teacher->id, 'item_key' => hash('sha256', Str::uuid()),
            'subject' => 'numeracy', 'difficulty' => 0, 'question' => $this->question()], ...$extra]);
    }
    private function assessment(User $teacher, array $extra = []): Assessment
    {
        return Assessment::create([...['created_by' => $teacher->id, 'title' => 'Practice evidence', 'subject' => 'numeracy',
            'quiz_type' => 'multiple_choice', 'delivery_method' => 'manual', 'target_section' => 'all', 'status' => 'published',
            'manual_questions' => array_fill(0, 5, $this->question())], ...$extra]);
    }
    private function submission(User $student, Assessment $assessment, int $correct = 4, array $extra = []): AssessmentSubmission
    {
        return AssessmentSubmission::create([...['user_id' => $student->id, 'assessment_id' => $assessment->id,
            'attempt_number' => 1, 'question_count' => 5, 'correct_count' => $correct, 'answers' => array_fill(0, 5, 'A'),
            'points' => $correct * 10, 'possible_points' => 50, 'submitted_at' => now()], ...$extra]);
    }

    public function test_student_identity_is_encrypted_and_public_views_use_the_id(): void
    {
        $teacher = $this->teacher(); $student = $this->student();
        $this->assertSame('Learner '.$student->student_number, $student->fresh()->name);
        $this->assertSame('Private Example Learner', StudentIdentity::find($student->id)->legal_name);
        $raw = DB::table('student_identities')->where('user_id', $student->id)->value('legal_name');
        $this->assertStringNotContainsString('Private Example Learner', $raw);
        $this->assertSame('Private Example Learner', StudentPrivacy::schoolName($student, $teacher));
        $outsider = User::factory()->teacher()->create(['section' => 'Masunurin']);
        $this->assertSame(StudentPrivacy::label($student), StudentPrivacy::schoolName($student, $outsider));
        StudentEnrollment::create(['student_number' => $student->student_number, 'name' => 'Private Example Learner', 'section' => $student->section, 'user_id' => $student->id]);
        $this->assertSame('School record', DB::table('student_enrollments')->value('name'));
        $this->actingAs($student)->get(route('student.learning.index'))->assertOk()->assertDontSee('Private Example Learner')->assertSee('Adaptive Practice');
        $this->get(route('teacher.learning.index'))->assertForbidden();
    }

    public function test_new_item_answers_are_hidden_and_review_is_server_graded_and_idempotent(): void
    {
        $teacher = $this->teacher(); $student = $this->student(); $item = $this->item($teacher, ['question' => [...$this->question(), 'passage' => 'Mia had two seeds. Her teacher gave her two more seeds. How many seeds does Mia have?']]);
        $review = LearningPractice::next($student, 'numeracy');
        $this->assertSame($item->id, $review->item_id);
        $page = $this->actingAs($student)->get(route('student.learning.index'))->assertOk()->assertDontSee('correct_answer');
        if (getenv('CAPTURE_THIRD_PAGES')) file_put_contents(storage_path('app/third-student.html'), $page->getContent());
        $data = ['answer' => 'B', 'version' => 0, 'attempt_key' => (string) Str::uuid(), 'correct' => true, 'quality' => 5];
        $this->post(route('student.learning.answer', $review), $data)->assertRedirect();
        $saved = $review->fresh();
        $this->assertFalse($saved->last_correct);
        $this->assertSame(1, $saved->interval_days);
        $this->assertTrue($saved->due_at->isFuture());
        $this->post(route('student.learning.answer', $review), $data)->assertRedirect();
        $this->assertDatabaseCount('learning_review_attempts', 1);
        $this->post(route('student.learning.answer', $review), [...$data, 'attempt_key' => (string) Str::uuid()])->assertSessionHasErrors('answer');
        $this->actingAs($this->student())->post(route('student.learning.answer', $review), $data)->assertNotFound();
    }

    public function test_due_review_uses_sm2_and_correct_answers_raise_ability_and_select_harder_items(): void
    {
        $teacher = $this->teacher(); $student = $this->student();
        $middle = $this->item($teacher); $hard = $this->item($teacher, ['difficulty' => 1]);
        $review = LearningPractice::next($student, 'numeracy');
        $result = LearningPractice::answer($student, $review, ['answer' => 'A', 'version' => 0, 'attempt_key' => (string) Str::uuid()]);
        $this->assertGreaterThan(0, $result['theta']);
        $this->assertSame($hard->id, LearningPractice::next($student, 'numeracy')->item_id);
        $this->travel(2)->days();
        LearningPractice::answer($student, $review->fresh(), ['answer' => 'A', 'version' => 1, 'attempt_key' => (string) Str::uuid()]);
        $this->assertSame(6, $review->fresh()->interval_days);
        $this->assertSame(2, $review->fresh()->repetitions);
    }

    public function test_other_sections_and_uncompleted_assessments_do_not_expose_items(): void
    {
        $teacher = $this->teacher(); $student = $this->student();
        $private = $this->item($teacher, ['assessment_id' => $this->assessment($teacher)->id]);
        $outsider = User::factory()->teacher()->create(['section' => 'Masunurin']);
        $this->item($outsider);
        $this->assertNull(LearningPractice::next($student, 'numeracy'));
        $this->submission($student, $private->assessment_id ? Assessment::find($private->assessment_id) : $this->assessment($teacher));
        $this->assertNotNull(LearningPractice::next($student, 'numeracy'));
    }

    public function test_competency_graph_rejects_cycles_cross_subject_and_other_teacher_edges(): void
    {
        $teacher = $this->teacher();
        $a = CurriculumMastery::save($teacher, ['code' => 'A', 'title' => 'Foundation', 'subject' => 'numeracy']);
        $b = CurriculumMastery::save($teacher, ['code' => 'B', 'title' => 'Advanced', 'subject' => 'numeracy', 'prerequisites' => [$a->id]]);
        foreach ([[$a, [$b->id]], [$b, [CurriculumMastery::save($teacher, ['code' => 'L', 'title' => 'Reading', 'subject' => 'literacy'])->id]],
            [$b, [CurriculumMastery::save($this->teacher(), ['code' => 'C', 'title' => 'Other', 'subject' => 'numeracy'])->id]]] as [$node, $parents]) {
            try { CurriculumMastery::save($teacher, ['code' => $node->code, 'title' => $node->title, 'subject' => $node->subject, 'prerequisites' => $parents], $node); $this->fail('Invalid prerequisite accepted'); }
            catch (ValidationException $exception) { $this->assertArrayHasKey('prerequisites', $exception->errors()); }
        }
        $this->assertSame([], $a->fresh()->prerequisites);
    }

    public function test_mastery_gate_requires_actual_eighty_percent_and_five_distinct_items(): void
    {
        $teacher = $this->teacher(); $student = $this->student();
        $base = CurriculumMastery::save($teacher, ['code' => 'BASE', 'title' => 'Foundation', 'subject' => 'numeracy']);
        $advanced = CurriculumMastery::save($teacher, ['code' => 'ADV', 'title' => 'Advanced', 'subject' => 'numeracy', 'prerequisites' => [$base->id]]);
        $assessment = $this->assessment($teacher, ['competency_id' => $advanced->id]);
        $this->actingAs($student)->get(route('student.assessments.show', $assessment))->assertSessionHasErrors('mastery');
        for ($i = 0; $i < 5; $i++) {
            $item = $this->item($teacher, ['competency_id' => $base->id]);
            $review = LearningReview::create(['user_id' => $student->id, 'item_id' => $item->id, 'due_at' => now()]);
            LearningPractice::answer($student, $review, ['answer' => $i === 4 ? 'B' : 'A', 'version' => 0, 'attempt_key' => (string) Str::uuid()]);
            if ($i < 4) $this->assertNotEmpty(CurriculumMastery::blockers($student, $advanced->id));
        }
        $this->assertSame([], CurriculumMastery::blockers($student, $advanced->id));
        $this->assertEquals(80, CurriculumMastery::evidence($student, $base)['score']);
        $this->assertEquals(0, $student->practiceCoinBalance());
    }

    public function test_rewards_use_distinct_successful_assessments_and_permanent_earned_badges(): void
    {
        $teacher = $this->teacher(); $student = $this->student();
        $start = now()->subDays(12);
        for ($i=0; $i<12; $i++) {
            $assessment = $this->assessment($teacher);
            $this->submission($student, $assessment, 4, ['submitted_at' => $start->copy()->addDays($i)]);
            $this->submission($student, $assessment, 5, ['attempt_number' => 2, 'submitted_at' => $start->copy()->addDays($i)]);
        }
        $summary = LearningRewards::summary($student);
        $this->assertSame(12, $summary['completed']);
        $this->assertEquals(2, DB::table('learning_rewards')->max('multiplier'));
        $this->assertSame($summary['points'], LearningRewards::summary($student)['points']);
        $this->assertSame(12, DB::table('learning_rewards')->count());
        $this->travel(30)->days();
        $after = LearningRewards::summary($student);
        $this->assertSame(0, $after['streak']);
        $this->assertTrue($after['badges'][1]['unlocked']);
        $this->assertSame(0, $student->practiceCoinBalance());
    }

    public function test_rounded_scores_and_unreviewed_oral_results_do_not_unlock_rewards(): void
    {
        $teacher = $this->teacher(); $student = $this->student();
        $this->submission($student, $this->assessment($teacher), 39, ['question_count' => 49]); // 79.59%, displayed as 80%
        $oral = $this->assessment($teacher, ['subject' => 'literacy', 'assessment_type' => 'oral_reading']);
        $this->submission($student, $oral, 0, ['question_count' => 0, 'phil_iri' => ['assessment_type' => 'oral_reading', 'word_count' => 100, 'miscues' => null, 'marked_miscues' => 0]]);
        $this->assertSame(0, LearningRewards::summary($student)['completed']);
    }

    public function test_teacher_can_manage_bank_and_mapping_but_other_roles_cannot(): void
    {
        $teacher = $this->teacher(); $student = $this->student();
        $this->actingAs($teacher)->post(route('teacher.learning.competency'), ['code' => 'M6-LOCAL', 'title' => 'Addition', 'subject' => 'numeracy'])->assertRedirect();
        $skill = LearningCompetency::first();
        $assessment = $this->assessment($teacher);
        $this->patch(route('teacher.learning.map', $assessment), ['competency_id' => $skill->id])->assertRedirect();
        $this->post(route('teacher.learning.item'), [...$this->question(), 'subject' => 'numeracy', 'difficulty' => 0, 'competency_id' => $skill->id])->assertRedirect();
        $this->assertDatabaseCount('learning_items', 1);
        $page = $this->get(route('teacher.learning.index'))->assertOk()->assertSee('Class competency evidence');
        if (getenv('CAPTURE_THIRD_PAGES')) file_put_contents(storage_path('app/third-teacher.html'), $page->getContent());
        $demo = $this->get(route('teacher.learning.demo'))->assertOk()->assertSee('Synthetic demonstration');
        if (getenv('CAPTURE_THIRD_PAGES')) file_put_contents(storage_path('app/third-demo.html'), $demo->getContent());
        $this->actingAs($this->teacher())->patch(route('teacher.learning.map', $assessment), ['competency_id' => null])->assertNotFound();
        $this->actingAs($student)->post(route('teacher.learning.item'), [])->assertForbidden();
        $this->get(route('teacher.learning.demo'))->assertForbidden();
    }

    public function test_calibration_reports_insufficient_evidence_without_inventing_parameters(): void
    {
        $teacher = $this->teacher(); $item = $this->item($teacher, ['difficulty' => 1]);
        $result = LearningPractice::calibrate($teacher, 'numeracy');
        $this->assertSame('insufficient_data', $result['status']);
        $this->assertSame(0, $result['responses']);
        $this->assertEquals(1, $item->fresh()->difficulty);
        $this->assertSame('provisional_band', $item->fresh()->difficulty_source);
    }

    public function test_calibration_uses_real_connected_mixed_responses_and_latest_person_item_only(): void
    {
        $teacher = $this->teacher(); $items = collect(range(1, 5))->map(fn ($i) => $this->item($teacher));
        foreach (range(1,20) as $person) {
            $student = $this->student();
            foreach ($items as $index => $item) {
                $review = LearningReview::create(['user_id' => $student->id, 'item_id' => $item->id, 'due_at' => now()]);
                LearningPractice::answer($student, $review, ['answer' => $person <= 18 - 3*$index ? 'A' : 'B', 'version' => 0, 'attempt_key' => (string) Str::uuid()]);
            }
        }
        $repeat = LearningReview::first();
        $repeat->update(['due_at' => now()->subMinute()]);
        LearningPractice::answer(User::findOrFail($repeat->user_id), $repeat->fresh(), ['answer' => 'A', 'version' => 1, 'attempt_key' => (string) Str::uuid()]);
        $this->assertDatabaseCount('learning_review_attempts', 101);
        $result = LearningPractice::calibrate($teacher, 'numeracy');
        $this->assertSame('locally_estimated', $result['status']);
        $this->assertSame(100, $result['responses']);
        $this->assertLessThan($items->last()->fresh()->difficulty, $items->first()->fresh()->difficulty);
        $this->assertSame('rasch_estimated', $items->first()->fresh()->difficulty_source);
    }

    public function test_pdf_is_an_authorized_download_and_other_students_cannot_fetch_it(): void
    {
        $teacher = $this->teacher(); $student = $this->student();
        $assessment = $this->assessment($teacher, ['worksheet_number' => 2, 'target_section' => 'section_a']);
        $response = $this->actingAs($student)->get(route('worksheets.pdf', $assessment))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
        $student->update(['section' => 'Masunurin']);
        $this->get(route('worksheets.pdf', $assessment))->assertNotFound();
        $this->actingAs($this->teacher())->get(route('worksheets.pdf', $assessment))->assertNotFound();
        $this->actingAs($teacher)->get(route('worksheets.pdf', $assessment))->assertOk();
    }

    public function test_disconnected_or_uniform_responses_do_not_claim_a_common_calibration(): void
    {
        $teacher = $this->teacher(); $items = collect(range(1, 5))->map(fn ($i) => $this->item($teacher));
        foreach (range(1,20) as $person) {
            $student = $this->student();
            foreach (($person <= 10 ? $items->take(2) : $items->slice(2)) as $item) {
                $review = LearningReview::create(['user_id' => $student->id, 'item_id' => $item->id, 'due_at' => now()]);
                LearningPractice::answer($student, $review, ['answer' => $person % 2 ? 'A' : 'B', 'version' => 0, 'attempt_key' => (string) Str::uuid()]);
            }
        }
        $result = LearningPractice::calibrate($teacher, 'numeracy');
        $this->assertSame(20, $result['learners']);
        $this->assertSame(5, $result['items']);
        $this->assertSame('insufficient_data', $result['status']);
        DB::table('learning_review_attempts')->update(['correct' => true]);
        $uniform = LearningPractice::calibrate($teacher, 'numeracy');
        $this->assertSame(0, $uniform['items']);
        $this->assertSame('insufficient_data', $uniform['status']);
        $this->assertEquals(0, $items->first()->fresh()->difficulty);
    }

    public function test_oral_fluency_metrics_require_real_time_and_tagged_comprehension_uses_answer_snapshot(): void
    {
        $teacher = $this->teacher(); $student = $this->student();
        $assessment = $this->assessment($teacher, ['subject' => 'literacy', 'assessment_type' => 'oral_reading']);
        $submission = $this->submission($student, $assessment, 0, ['question_count' => 0, 'phil_iri' => [
            'assessment_type' => 'oral_reading', 'word_count' => 100, 'miscues' => 10, 'reading_seconds' => 120, 'reviewed_at' => now()->toIso8601String(), 'reviewed_by' => $teacher->id]]);
        $result = PhilIri::forSubmission($submission);
        $this->assertEquals(10, $result['miscue_percent']);
        $this->assertEquals(45, $result['correct_words_per_minute']);
        $this->assertEquals(50, $result['words_per_minute']);
        $result['reading_seconds'] = null;
        $this->assertNull(PhilIri::calculate($result)['correct_words_per_minute']);
        $submission->question_snapshot = [[...$this->question(), 'comprehension_skill' => 'literal'], [...$this->question(), 'comprehension_skill' => 'inferential'], $this->question()];
        $submission->answers = ['A', 'B', 'A'];
        $this->assertSame(['literal' => ['correct' => 1, 'total' => 1], 'inferential' => ['correct' => 0, 'total' => 1]], PhilIri::comprehensionBreakdown($submission));
    }
}
