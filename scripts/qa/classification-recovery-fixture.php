<?php

// Controlled local test fixtures only. This file is never exposed through a web route.
declare(strict_types=1);
use App\Models\Assessment;
use App\Models\AssessmentProgress;
use App\Models\AssessmentRetakeRequest;
use App\Models\AssessmentSubmission;
use App\Models\MLPrediction;
use App\Models\PracticeCoinTransaction;
use App\Models\User;
use App\Support\PhilIri;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$stateFile = $root.'/storage/app/classification-recovery-runtime.json';
$action = $argv[1] ?? 'snapshot';
if ($action === 'setup') {
    if (is_file($stateFile)) {
        throw new RuntimeException('Remove the previous controlled fixtures through cleanup before creating another run.');
    }
    $runtime = ['environment' => [
        'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_NAME' => 'PGAALS controlled evidence',
        'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_URL' => 'http://127.0.0.1:8097',
        'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'pgaals_evidence_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(3)).'_testing',
        'SESSION_DRIVER' => 'database', 'SESSION_DOMAIN' => 'null', 'SESSION_SECURE_COOKIE' => 'false', 'ASSET_URL' => 'null',
        'CACHE_DRIVER' => 'file', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        'ADMIN_BOOTSTRAP_ENABLED' => 'false', 'ADMIN_SYNC_PASSWORD' => 'false', 'OPENAI_TUTOR_ENABLED' => 'false',
        'ML_PREDICTIONS_ENABLED' => 'true', 'ML_PREDICTION_API_URL' => 'http://127.0.0.1:8099',
        'ML_API_TOKEN' => bin2hex(random_bytes(24)),
    ]];
} else {
    $runtime = json_decode(file_get_contents($stateFile), true, flags: JSON_THROW_ON_ERROR);
}
foreach ($runtime['environment'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$database = (string) config('database.connections.mysql.database');
if (! app()->environment('testing') || ! preg_match('/^pgaals_evidence_[0-9_]+[a-f0-9]+_testing$/', $database)) {
    throw new RuntimeException('Refusing fixtures outside the controlled test database.');
}
$config = config('database.connections.mysql');
$admin = new PDO('mysql:host='.$config['host'].';port='.$config['port'].';charset=utf8mb4',
    $config['username'], (string) ($config['password'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($action === 'cleanup') {
    DB::disconnect();
    $admin->exec('DROP DATABASE `'.$database.'`');
    unlink($stateFile);
    echo "Removed controlled test fixtures.\n";
    exit;
}
if ($action === 'setup') {
    $admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
        throw new RuntimeException('Unable to create controlled test schema.');
    }
    $password = 'Evidence-only-'.bin2hex(random_bytes(10));
    $teacher = User::create(['name' => 'Controlled Test Teacher', 'email' => 'teacher@evidence.example.invalid',
        'role' => 'teacher', 'section' => 'Magalang', 'approval_status' => 'approved', 'approved_at' => now(),
        'email_verified_at' => now(), 'password' => $password]);
    $student = User::create(['name' => 'Controlled Test Learner', 'student_number' => 'TEST-EVIDENCE-001',
        'email' => 'student@evidence.example.invalid', 'role' => 'student', 'section' => 'Magalang',
        'approval_status' => 'approved', 'approved_at' => now(), 'email_verified_at' => now(), 'password' => $password]);
    $questions = array_map(fn ($index) => ['question' => 'Controlled test question '.($index + 1).': choose option A.',
        'answers' => ['A' => 'Option A', 'B' => 'Option B', 'C' => 'Option C', 'D' => 'Option D'],
        'correct_answer' => 'A', 'difficulty' => 'instructional'], range(0, 2));
    $make = fn ($label, $overrides = []) => Assessment::create(array_merge([
        'created_by' => $teacher->id, 'title' => '[TEST] '.$label, 'subject' => 'literacy',
        'assessment_type' => 'silent_reading', 'quiz_type' => 'flashcards', 'delivery_method' => 'manual',
        'target_section' => 'all', 'status' => 'published', 'retry_limit' => 0,
        'question_time_limit_seconds' => 10, 'story_title' => 'Controlled software test',
        'story_description' => implode(' ', array_fill(0, 100, 'word')).'.', 'manual_questions' => $questions,
    ], $overrides));
    $assessmentIds = [];
    foreach (['reading_recovery' => 'Reading interruption', 'lost_response' => 'Lost response retry',
        'concurrent_submit' => 'Concurrent duplicate submissions', 'question_timeout' => 'Question timer recovery'] as $key => $label) {
        $assessmentIds[$key] = $make($label, ['question_time_limit_seconds' => $key === 'question_timeout' ? 10 : 120])->id;
    }
    $assessmentIds['numeracy'] = $make('Numeracy timer recovery', ['subject' => 'numeracy', 'assessment_type' => 'worksheet',
        'quiz_type' => 'worksheet', 'worksheet_number' => 1, 'worksheet_total' => 20, 'manual_questions' => []])->id;
    $submissionIds = [];
    foreach (['conflict' => false, 'oral_correction' => true, 'oral_unavailable' => true] as $key => $oral) {
        $assessment = $make($key, ['assessment_type' => $oral ? 'oral_reading' : 'silent_reading',
            'manual_questions' => $oral ? [] : $questions]);
        $profile = $oral ? PhilIri::calculate(['assessment_type' => 'oral_reading', 'word_count' => 100,
            'miscues' => null, 'marked_miscues' => 20, 'reading_seconds' => 60, 'reviewed_at' => null,
            'question_count' => 0, 'correct_count' => 0]) : null;
        $submission = AssessmentSubmission::create(['assessment_id' => $assessment->id, 'user_id' => $student->id,
            'attempt_number' => 1, 'answers' => $oral ? [] : ['A', 'B', 'C'], 'question_snapshot' => $oral ? [] : $questions,
            'correct_count' => $oral ? 0 : 1, 'question_count' => $oral ? 0 : 3,
            'points' => $oral ? 0 : 50, 'possible_points' => $oral ? 0 : 150, 'phil_iri' => $profile, 'submitted_at' => now()]);
        $progress = AssessmentProgress::forAttempt($assessment, $student, 1);
        $progress->update(['submission_id' => $submission->id,
            'state' => ['phase' => 'finished', 'answers' => $submission->answers, 'reading_seconds' => 60, 'timer_status' => 'finished']]);
        MLPrediction::create(['assessment_submission_id' => $submission->id, 'student_id' => $student->id,
            'model_name' => 'controlled_browser_fixture', 'prediction' => 'Independent',
            'confidence_score' => .91, 'input_data' => [], 'source_revision' => 0]);
        $submissionIds[$key] = $submission->id;
    }
    $runtime += ['teacher' => ['email' => $teacher->email, 'password' => $password, 'id' => $teacher->id],
        'student' => ['email' => $student->email, 'password' => $password, 'id' => $student->id],
        'assessments' => $assessmentIds, 'submissions' => $submissionIds];
    file_put_contents($stateFile, json_encode($runtime, JSON_PRETTY_PRINT));
    chmod($stateFile, 0600);
    echo "Controlled fixtures created; runtime configuration kept in private local storage.\n";
    exit;
}
if ($action !== 'snapshot') {
    throw new RuntimeException('Unsupported fixture operation.');
}
$id = (int) ($argv[2] ?? 0);
if (! in_array($id, $runtime['assessments'], true)) {
    throw new RuntimeException('Snapshot is restricted to this run\'s controlled assessments.');
}
$submissions = AssessmentSubmission::where('assessment_id', $id)->where('user_id', $runtime['student']['id'])->get();
$coins = PracticeCoinTransaction::whereIn('assessment_submission_id', $submissions->pluck('id'))->get();
$progress = AssessmentProgress::where('assessment_id', $id)->where('user_id', $runtime['student']['id'])->latest('id')->first();
echo json_encode(['assessment_id' => $id, 'progress_rows' => AssessmentProgress::where('assessment_id', $id)->count(),
    'result_rows' => $submissions->count(), 'result_ids' => $submissions->pluck('id'),
    'reward_rows' => $coins->count(), 'reward_coins' => (int) $coins->sum('amount'),
    'remaining_retake_tokens' => (int) AssessmentRetakeRequest::where('assessment_id', $id)->where('user_id', $runtime['student']['id'])->sum('remaining_tries'),
    'progress' => $progress ? ['id' => $progress->id, 'attempt_number' => $progress->attempt_number,
        'revision' => $progress->revision, 'submission_id' => $progress->submission_id, 'state' => $progress->state] : null], JSON_THROW_ON_ERROR);
