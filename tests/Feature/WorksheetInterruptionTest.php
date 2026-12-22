<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentProgress;
use App\Models\User;
use App\Support\NumeracyWorksheets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorksheetInterruptionTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $student = User::factory()->create();
        $teacher = User::factory()->teacher()->create();
        $assessment = Assessment::create(['created_by' => $teacher->id, 'title' => 'Timer recovery test',
            'subject' => 'numeracy', 'quiz_type' => 'worksheet', 'delivery_method' => 'manual', 'assessment_type' => 'worksheet',
            'worksheet_number' => 1, 'worksheet_total' => 20, 'target_section' => 'all', 'status' => 'published', 'manual_questions' => []]);
        $progress = AssessmentProgress::forAttempt($assessment, $student, 1);
        $worksheet = NumeracyWorksheets::find(1);
        $key = null;
        foreach ($worksheet['pages'] as $pageIndex => $page) {
            foreach ($page['responses'] as $responseKey => $response) {
                if (! $key && isset($response['game'])) {
                    $key = $pageIndex.':'.$responseKey;
                }
            }
        }
        $payload = ['attempt_key' => $progress->attempt_key, 'revision' => 1, 'page' => 0, 'step' => 'answer',
            'pages' => array_map(fn () => ['text' => '', 'strokes' => [], 'responses' => []], $worksheet['pages']),
            'game_timers' => [$key => (int) floor(microtime(true) * 1000) + 30000]];

        return [$student, $assessment, $progress, $payload, $key];
    }

    public function test_deadlines_survive_saved_progress_and_cannot_be_extended_by_later_autosaves(): void
    {
        [$student, $assessment, $progress, $payload, $key] = $this->fixture();
        $url = route('worksheets.save', $assessment);
        $this->actingAs($student)->postJson($url, $payload)->assertOk();
        $deadline = $payload['game_timers'][$key];
        $payload['revision'] = 2;
        $payload['game_timers'][$key] += 60000;
        $this->postJson($url, $payload)->assertOk();
        $this->assertSame($deadline, $progress->fresh()->state['game_timers'][$key]);
        $payload['revision'] = 1;
        $payload['pages'][0]['text'] = 'Delayed older write';
        $this->postJson($url, $payload)->assertOk();
        $this->assertSame('', $progress->fresh()->state['pages'][0]['text']);
        $this->assertSame(2, $progress->fresh()->revision);
        $this->assertDatabaseCount('assessment_submissions', 0);
        $this->assertDatabaseCount('practice_coin_transactions', 0);
    }

    public function test_timer_keys_must_belong_to_real_worksheet_items(): void
    {
        [$student, $assessment, , $payload] = $this->fixture();
        $payload['game_timers'] = ['99:999-999' => 1000000000000];
        $this->actingAs($student)->postJson(route('worksheets.save', $assessment), $payload)->assertUnprocessable();
        $this->assertDatabaseCount('assessment_submissions', 0);
    }

    public function test_pending_game_position_and_selected_answers_resume_without_a_new_deadline(): void
    {
        [$student, $assessment, $progress, $payload, $timerKey] = $this->fixture();
        [$page, $key] = explode(':', $timerKey);
        $payload['game_cursor'] = ['page' => (int) $page, 'key' => $key, 'checked' => false];
        $payload['pages'][(int) $page]['responses'][$key] = ['divisors' => ['2', '3']];
        $url = route('worksheets.save', $assessment);
        $this->actingAs($student)->postJson($url, $payload)->assertOk();
        $state = $progress->fresh()->state;
        // MySQL JSON object key order is not significant.
        foreach (['page', 'key', 'checked'] as $field) {
            $this->assertSame($payload['game_cursor'][$field], $state['game_cursor'][$field]);
        }
        $this->assertSame(['2', '3'], $state['pages'][(int) $page]['responses'][$key]['divisors']);
        $this->assertSame($payload['game_timers'][$timerKey], $state['game_timers'][$timerKey]);
        $payload['revision'] = 2;
        $payload['game_cursor']['checked'] = true;
        $this->postJson($url, $payload)->assertOk();
        $payload['revision'] = 1;
        $payload['game_cursor']['checked'] = false;
        $this->postJson($url, $payload)->assertOk();
        $this->assertTrue($progress->fresh()->state['game_cursor']['checked']);
        $this->assertDatabaseCount('assessment_submissions', 0);
        $this->assertDatabaseCount('practice_coin_transactions', 0);
    }

    public function test_game_position_cannot_reference_a_missing_item(): void
    {
        [$student, $assessment, , $payload] = $this->fixture();
        $payload['game_cursor'] = ['page' => 0, 'key' => '999-999', 'checked' => false];
        $this->actingAs($student)->postJson(route('worksheets.save', $assessment), $payload)->assertUnprocessable();
    }
}
