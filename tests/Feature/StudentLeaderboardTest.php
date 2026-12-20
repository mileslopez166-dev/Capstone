<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentLeaderboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_view_all_section_leaderboard_ranked_by_points(): void
    {
        $teacher = User::factory()->teacher()->create();
        $currentStudent = User::factory()->create([
            'name' => 'Miles Lopez',
            'section' => 'Magalang',
            'approval_status' => 'approved',
        ]);
        $topStudent = User::factory()->create([
            'name' => 'Lyra Vale',
            'section' => 'Masunurin',
            'approval_status' => 'approved',
            'gender' => 'female',
        ]);

        $assessment = $this->assessment($teacher);
        $this->submission($assessment, $currentStudent, 250, 1, 2);
        $this->submission($assessment, $topStudent, 500, 2, 2);

        $response = $this->actingAs($currentStudent)->get(route('student.leaderboard'));

        $response
            ->assertOk()
            ->assertSeeText('All Sections Rankings')
            ->assertSeeText('Lyra Vale')
            ->assertSeeText('Miles Lopez')
            ->assertSee('data-character="lyra"', false)
            ->assertSeeText('#2')
            ->assertSee('href="'.route('student.leaderboard').'"', false);
    }

    public function test_student_can_filter_leaderboard_by_section(): void
    {
        $teacher = User::factory()->teacher()->create();
        $sectionAStudent = User::factory()->create([
            'name' => 'Nova Finch',
            'section' => 'Magalang',
            'approval_status' => 'approved',
        ]);
        $sectionBStudent = User::factory()->create([
            'name' => 'Rowan Moss',
            'section' => 'Masunurin',
            'approval_status' => 'approved',
        ]);

        $assessment = $this->assessment($teacher);
        $this->submission($assessment, $sectionAStudent, 250, 1, 2);
        $this->submission($assessment, $sectionBStudent, 500, 2, 2);

        $response = $this->actingAs($sectionAStudent)->get(route('student.leaderboard', ['scope' => 'section_a']));

        $response
            ->assertOk()
            ->assertSeeText('Magalang Rankings')
            ->assertSeeText('Nova Finch')
            ->assertDontSeeText('Rowan Moss');
    }

    public function test_leaderboard_shows_rank_tier_effect_labels(): void
    {
        $teacher = User::factory()->teacher()->create();
        $students = collect([
            ['name' => 'Top Reader', 'points' => 1500],
            ['name' => 'Second Reader', 'points' => 1250],
            ['name' => 'Third Reader', 'points' => 1000],
            ['name' => 'Fourth Reader', 'points' => 750],
            ['name' => 'Fifth Reader', 'points' => 500],
            ['name' => 'Sixth Reader', 'points' => 250],
        ])->map(fn (array $entry) => [
            'student' => User::factory()->create([
                'name' => $entry['name'],
                'section' => 'Magalang',
                'approval_status' => 'approved',
            ]),
            'points' => $entry['points'],
        ]);

        $assessment = $this->assessment($teacher);
        $students->each(fn (array $entry) => $this->submission($assessment, $entry['student'], $entry['points'], intdiv($entry['points'], 250), 6));

        $this->actingAs($students->last()['student'])
            ->get(route('student.leaderboard'))
            ->assertOk()
            ->assertSeeText('Flaming')
            ->assertSeeText('Diamond')
            ->assertSeeText('Platinum')
            ->assertSeeText('Gold')
            ->assertSeeText('Silver')
            ->assertSeeText('Bronze');
    }

    public function test_leaderboard_displays_only_the_top_ten_but_keeps_the_students_full_rank(): void
    {
        $teacher = User::factory()->teacher()->create();
        $students = collect(range(1, 11))->map(fn (int $points) => User::factory()->create([
            'name' => 'Leaderboard Student '.$points,
            'approval_status' => 'approved',
        ]));
        $assessment = $this->assessment($teacher);
        $students->each(fn (User $student, int $index) => $this->submission($assessment, $student, (11 - $index) * 250, 11 - $index, 11));
        $lastStudent = $students->last();

        $this->actingAs($lastStudent)->get(route('student.leaderboard'))
            ->assertOk()
            ->assertSeeText('Top 10 Students')
            ->assertSeeText('Leaderboard Student 2')
            ->assertSeeText('You are currently #11')
            ->assertViewHas('currentStudentRank', 11)
            ->assertViewHas('leaderboard', fn ($entries) => $entries->count() === 10 && ! $entries->contains(fn ($entry): bool => $entry['student']->is($lastStudent)));

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertViewHas('studentRank', 11);
    }

    public function test_non_student_can_not_view_student_leaderboard(): void
    {
        $teacher = User::factory()->teacher()->create();

        $this->actingAs($teacher)
            ->get(route('student.leaderboard'))
            ->assertForbidden();
    }

    public function test_retries_use_only_the_best_score_and_count_one_completed_activity(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create(['approval_status' => 'approved', 'section' => 'Magalang']);
        $assessment = $this->assessment($teacher);
        $this->actingAs($student);

        foreach ([250, 500, 0, 250, 500] as $index => $points) {
            $this->submission($assessment, $student, $points, intdiv($points, 250), 2);
            $expectedPoints = $index === 0 ? 50 : 100;
            $this->get(route('student.leaderboard'))->assertOk()
                ->assertViewHas('leaderboard', function ($entries) use ($student, $expectedPoints): bool {
                    $entry = $entries->firstWhere('student.id', $student->id);

                    return $entry['points'] === $expectedPoints
                        && $entry['completed'] === 1
                        && $entry['accuracy'] === $expectedPoints;
                });
        }

        $this->assertDatabaseCount('assessment_submissions', 5);
    }

    public function test_best_scores_are_added_across_distinct_activities_not_distinct_point_values(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create(['approval_status' => 'approved']);
        foreach ([500, 500, 0] as $bestPoints) {
            $assessment = $this->assessment($teacher);
            $this->submission($assessment, $student, 0, 0, 2);
            $this->submission($assessment, $student, $bestPoints, intdiv($bestPoints, 250), 2);
            $this->submission($assessment, $student, 0, 0, 2);
        }

        $this->actingAs($student)->get(route('student.leaderboard'))->assertOk()
            ->assertViewHas('leaderboard', function ($entries): bool {
                $entry = $entries->sole();

                return $entry['points'] === 200 && $entry['completed'] === 3 && $entry['accuracy'] === 67;
            });
        $this->assertDatabaseCount('assessment_submissions', 9);
    }

    public function test_best_attempt_rule_applies_to_every_section_and_each_student_separately(): void
    {
        $teacher = User::factory()->teacher()->create();
        $assessment = $this->assessment($teacher);
        $students = collect(['Magalang', 'Masunurin', 'Matapat'])->map(function (string $section, int $index) use ($assessment) {
            $student = User::factory()->create(['section' => $section, 'approval_status' => 'approved']);
            $this->submission($assessment, $student, ($index + 1) * 250, $index + 1, 3);
            $this->submission($assessment, $student, 0, 0, 3);
            $this->submission($assessment, $student, ($index + 1) * 250, $index + 1, 3);

            return $student;
        });

        $this->actingAs($students->first());
        foreach (['section_a', 'section_b', 'section_c'] as $index => $scope) {
            $this->get(route('student.leaderboard', ['scope' => $scope]))->assertOk()
                ->assertViewHas('leaderboard', function ($entries) use ($students, $index): bool {
                    $entry = $entries->sole();

                    return $entry['student']->is($students[$index])
                        && $entry['points'] === (int) round(($index + 1) * 100 / 3) && $entry['completed'] === 1;
                });
        }
        $this->get(route('student.leaderboard'))->assertOk()
            ->assertViewHas('leaderboard', fn ($entries): bool => $entries->pluck('points')->all() === [100, 67, 33]);
    }

    public function test_repeated_attempts_cannot_inflate_rank_or_profile_badges(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create(['approval_status' => 'approved']);
        $topStudent = User::factory()->create(['approval_status' => 'approved']);
        $assessment = $this->assessment($teacher);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->submission($assessment, $student, 250, 1, 2);
        }
        $this->submission($assessment, $topStudent, 500, 2, 2);

        $this->actingAs($student)->get(route('student.leaderboard'))->assertOk()
            ->assertViewHas('currentStudentRank', 2)
            ->assertSee('title="Diamond tier - rank #2"', false);
        $this->get(route('profile.edit'))->assertOk()
            ->assertViewHas('studentRank', 2)
            ->assertViewHas('studentRankTier', ['label' => 'Diamond', 'icon' => 'diamond']);
    }

    private function assessment(User $teacher): Assessment
    {
        return Assessment::query()->create([
            'created_by' => $teacher->id,
            'title' => 'Leaderboard Mission',
            'leaderboard_enabled' => true,
            'subject' => 'literacy',
            'quiz_type' => 'multiple_choice',
            'delivery_method' => 'manual',
            'target_section' => 'all',
            'assessment_type' => 'silent_reading',
            'focus_areas' => ['Reading Fluency'],
            'instructions' => 'Answer carefully.',
            'status' => 'published',
            'manual_questions' => [],
        ]);
    }

    private function submission(Assessment $assessment, User $student, int $points, int $correct, int $questions): void
    {
        AssessmentSubmission::query()->create([
            'assessment_id' => $assessment->id,
            'user_id' => $student->id,
            'attempt_number' => $assessment->submissions()->where('user_id', $student->id)->count() + 1,
            'answers' => [],
            'correct_count' => $correct,
            'question_count' => $questions,
            'points' => $points,
            'possible_points' => 500,
            'submitted_at' => now(),
        ]);
    }
}
