<?php

namespace Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

// Runs against an existing Laravel host without changing that host's routes or database.
class ManualDecisionTreeIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $package = dirname(__DIR__);
        require_once $package.'/laravel/app/Http/Controllers/Admin/ManualDecisionTreeController.php';
        View::addLocation($package.'/laravel/resources/views');
        Route::middleware('web')->group($package.'/laravel/routes/manual_decision_tree.php');
        Route::getRoutes()->refreshNameLookups();
        Gate::define('use-manual-decision-tree', fn ($user) => $user->role === 'admin');
        config(['manual_decision_tree.api_url' => 'http://manual-dt.test:8002', 'manual_decision_tree.token' => 'test-token']);
        Http::preventStrayRequests();
    }

    public function test_only_an_administrator_can_open_or_run_evaluation(): void
    {
        $this->get('/admin/manual-decision-tree')->assertRedirect();
        $this->actingAs(new GenericUser(['id' => 1, 'role' => 'student']))
            ->get('/admin/manual-decision-tree')->assertForbidden();
        $this->post('/admin/manual-decision-tree/evaluate', $this->payload())->assertForbidden();
        $this->actingAs(new GenericUser(['id' => 2, 'role' => 'admin']))
            ->get('/admin/manual-decision-tree')->assertOk()->assertSeeText('Evaluate Decision Tree');
        Http::assertNothingSent();
    }

    public function test_manual_upload_only_is_sent_and_a_complete_report_is_rendered(): void
    {
        $report = [
            'evaluated_at' => '2026-11-23T00:00:00+00:00',
            'dataset' => ['rows' => 30, 'development_rows' => 24, 'test_rows' => 6,
                'features' => ['score', 'attempts', 'previous_score'],
                'class_distribution' => ['Beginning' => 10, 'Developing' => 10, 'Proficient' => 10], 'learners' => 30],
            'protocol' => ['holdout' => 'learner-grouped holdout', 'validation' => '5-fold stratified learner-grouped cross-validation'],
            'parameters' => ['max_depth' => 3, 'min_samples_leaf' => 1],
            'validation' => ['accuracy' => .8, 'precision_macro' => .7, 'recall_macro' => .75, 'f1_macro' => .72, 'f1_standard_deviation' => .03],
            'held_out' => ['accuracy' => .8333, 'precision_macro' => .83, 'recall_macro' => .83, 'f1_macro' => .83,
                'classification_report' => 'Held-out report', 'labels' => ['Beginning', 'Developing', 'Proficient'],
                'confusion_matrix' => [[2, 0, 0], [0, 2, 0], [0, 1, 1]]],
            'markdown' => '# Example held-out report',
        ];
        Http::fake(['manual-dt.test:8002/evaluate' => Http::response($report)]);
        $this->actingAs(new GenericUser(['id' => 2, 'role' => 'admin']))
            ->post('/admin/manual-decision-tree/evaluate', $this->payload())
            ->assertOk()->assertSeeText('Decision Tree evaluation results')
            ->assertSeeText('83.33%')->assertSeeText('Held-out report')
            ->assertSeeText('Download Markdown report');
        Http::assertSent(fn ($request) => $request->hasHeader('X-Evaluation-Token', 'test-token')
            && $request['csv_text'] === file_get_contents(dirname(__DIR__).'/laravel/resources/manual-decision-tree/sample.csv')
            && $request['feature_columns'] === ['score', 'attempts', 'previous_score']
            && $request['target_column'] === 'proficiency_label'
            && $request['group_column'] === 'learner_code');
        Http::assertSentCount(1);
    }

    public function test_missing_file_and_service_errors_keep_a_useful_message(): void
    {
        $this->actingAs(new GenericUser(['id' => 2, 'role' => 'admin']));
        $this->post('/admin/manual-decision-tree/evaluate', [])->assertSessionHasErrors('dataset');
        Http::assertNothingSent();
        Http::fake(['manual-dt.test:8002/evaluate' => Http::response(['detail' => 'More groups are required.'], 422)]);
        $this->from('/admin/manual-decision-tree')->post('/admin/manual-decision-tree/evaluate', $this->payload())
            ->assertRedirect('/admin/manual-decision-tree')->assertSessionHasErrors(['dataset' => 'More groups are required.']);
    }

    private function payload(): array
    {
        return [
            'dataset' => UploadedFile::fake()->createWithContent('example.csv', file_get_contents(dirname(__DIR__).'/laravel/resources/manual-decision-tree/sample.csv')),
            'feature_columns' => 'score,attempts,previous_score', 'target_column' => 'proficiency_label',
            'group_column' => 'learner_code', 'test_size' => '0.20', 'max_depth' => '3', 'min_samples_leaf' => '1',
        ];
    }
}
