<?php

use App\Models\AssessmentSubmission;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! str_ends_with((string) config('app.url'), '.example.invalid') || config('database.connections.mysql.database') !== 'pgaals_ci') {
    throw new RuntimeException('Refusing seed fixtures outside the disposable CI configuration.');
}
$migrator = app('migrator');
if ($migrator->repositoryExists()) {
    throw new RuntimeException('CI legacy seeding requires a fresh disposable database.');
}
$files = $migrator->getMigrationFiles(database_path('migrations'));
$paths = array_values(array_filter($files, fn ($path) => basename($path) !== '2026_12_19_000001_add_learning_support.php'));
if (Artisan::call('migrate', ['--path' => $paths, '--realpath' => true, '--force' => true]) !== 0) {
    throw new RuntimeException('Unable to prepare disposable legacy schema.');
}
$teacher = User::create(['name' => 'CI Teacher', 'email' => 'teacher@ci.example.invalid', 'role' => 'teacher',
    'section' => 'Magalang', 'approval_status' => 'approved', 'password' => bin2hex(random_bytes(24))]);
$student = User::create(['name' => 'CI Example Learner', 'student_number' => 'CI-PUPIL-001',
    'email' => 'learner@ci.example.invalid', 'role' => 'student', 'section' => 'Magalang',
    'approval_status' => 'approved', 'password' => bin2hex(random_bytes(24))]);
StudentEnrollment::create(['student_number' => $student->student_number, 'name' => 'CI Example Learner',
    'section' => 'Magalang', 'user_id' => $student->id, 'created_by' => $teacher->id]);
$question = ['question' => 'What is 1 + 1?', 'answers' => ['A' => '2', 'B' => '3', 'C' => '4', 'D' => '5'], 'correct_answer' => 'A'];
$assessment = $teacher->createdAssessments()->create(['title' => 'CI existing score', 'subject' => 'numeracy',
    'quiz_type' => 'multiple_choice', 'delivery_method' => 'manual', 'target_section' => 'all', 'status' => 'published',
    'manual_questions' => array_fill(0, 5, $question)]);
AssessmentSubmission::create(['user_id' => $student->id, 'assessment_id' => $assessment->id, 'attempt_number' => 1,
    'answers' => ['A', 'A', 'A', 'A', 'B'], 'correct_count' => 4, 'question_count' => 5,
    'points' => 40, 'possible_points' => 50, 'submitted_at' => now()]);
echo 'Disposable pre-migration student, roster and assessment fixtures created.'.PHP_EOL;
