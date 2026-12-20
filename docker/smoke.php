<?php

use App\Models\StudentIdentity;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

// This script is for the disposable compose.smoke.yaml stack, never a real school database.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! str_ends_with((string) config('app.url'), '.example.invalid') || config('database.connections.mysql.database') !== 'pgaals_ci') {
    fwrite(STDERR, 'Refusing smoke fixtures outside the disposable CI configuration.'.PHP_EOL);
    exit(1);
}
$response = Http::timeout(10)->get('http://127.0.0.1/login');
if (! $response->successful() || ! str_contains($response->body(), 'csrf-token')) {
    throw new RuntimeException('Login did not render.');
}
if (fileowner(base_path('bootstrap/cache/config.php')) !== posix_getpwnam('www-data')['uid']) {
    throw new RuntimeException('Release cache owner does not match the web worker.');
}
$snapshots = glob(storage_path('app/private/deployment-backups/*.sql'));
if (! $snapshots || filesize($snapshots[0]) === 0) {
    throw new RuntimeException('Release snapshot was not created.');
}
$student = User::where('student_number', 'CI-PUPIL-001')->firstOrFail();
if ($student->name !== 'Learner CI-PUPIL-001' || StudentIdentity::findOrFail($student->id)->legal_name !== 'CI Example Learner') {
    throw new RuntimeException('Legacy learner identity was not preserved.');
}
$submission = $student->assessmentSubmissions()->firstOrFail();
if ($submission->correct_count !== 4 || $submission->question_count !== 5 || $submission->points !== 40) {
    throw new RuntimeException('Legacy score was not preserved.');
}
if (! str_contains(file_get_contents($snapshots[0]), 'CI Example Learner')) {
    throw new RuntimeException('Snapshot did not precede the identity migration.');
}
Mail::raw('Disposable deployment transport test.', fn ($message) => $message
    ->to('smoke@example.invalid')->subject('AI-PGAALS deployment smoke test'));
echo 'Login, private release snapshot, legacy identity/score preservation and SMTP transport checks passed.'.PHP_EOL;
