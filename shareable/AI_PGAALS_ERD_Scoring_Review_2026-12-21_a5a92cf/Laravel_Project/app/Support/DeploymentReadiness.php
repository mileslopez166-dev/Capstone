<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DeploymentReadiness
{
    /** Return labels only: credentials and learner data must never enter the report. */
    public function checks(bool $schema = false, bool $services = false): array
    {
        $checks = [
            'PHP 8.3 or later' => PHP_VERSION_ID >= 80300,
            'Production or staging environment' => app()->environment(['production', 'staging']),
            'Debug output disabled' => ! config('app.debug'),
            'HTTPS application URL' => str_starts_with((string) config('app.url'), 'https://'),
            'Secure session cookies' => (bool) config('session.secure'),
            'Durable session storage' => ! in_array(config('session.driver'), ['array', 'cookie'], true),
            'Durable request-limit cache' => ! in_array(config('cache.default'), ['array', 'null'], true),
            'Configured delivery mailer' => ! in_array(config('mail.default'), ['log', 'array', null, ''], true),
            'Administrator identity configured' => filter_var(config('auth.bootstrap_admin.email'), FILTER_VALIDATE_EMAIL) !== false,
            'Writable application storage' => is_writable(storage_path()) && is_writable(base_path('bootstrap/cache')),
            'PDF image extension available' => extension_loaded('gd'),
        ];
        if (config('mail.default') === 'smtp') {
            $checks['SMTP host and sender configured'] = filled(config('mail.mailers.smtp.host'))
                && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) !== false;
        }
        if (config('auth.bootstrap_admin.enabled')) {
            $checks['Explicit strong bootstrap administrator credential'] = strlen((string) config('auth.bootstrap_admin.password')) >= 16
                && filter_var(config('auth.bootstrap_admin.email'), FILTER_VALIDATE_EMAIL) !== false;
        }
        $checks['Database connection'] = $this->databaseConnects();
        $checks['Legacy default administrator password retired'] = $checks['Database connection'] && $this->defaultAdministratorPasswordRetired();
        $checks['Existing application key is usable'] = $this->keyIsUsable($checks['Database connection']);
        if (config('ml.enabled')) {
            $checks['ML service credentials configured'] = strlen((string) config('ml.api_token')) >= 32 && strlen((string) config('ai_models.admin_token')) >= 32
                && config('ml.api_token') !== config('ai_models.admin_token');
            $checks['Background queue configured'] = config('queue.default') === 'database';
            if ($services) {
                $checks['ML service authenticates both credentials'] = $this->mlConnects();
            }
        }
        if ($schema) {
            $checks['All application migrations applied'] = $this->schemaIsCurrent();
        }

        return $checks;
    }

    public function schemaIsCurrent(): bool
    {
        try {
            $migrator = app('migrator');
            if (! $migrator->repositoryExists()) {
                return false;
            }
            $files = $migrator->getMigrationFiles([...$migrator->paths(), database_path('migrations')]);

            return array_diff(array_keys($files), $migrator->getRepository()->getRan()) === [];
        } catch (Throwable) {
            return false;
        }
    }

    private function databaseConnects(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function keyIsUsable(bool $connected): bool
    {
        try {
            $key = (string) config('app.key');
            if (str_starts_with($key, 'base64:')) {
                $key = base64_decode(substr($key, 7), true);
            }
            if (! is_string($key) || ! Encrypter::supported($key, config('app.cipher'))) {
                return false;
            }
            $encrypter = new Encrypter($key, config('app.cipher'));
            if ($connected) {
                foreach (['student_identities' => 'legal_name', 'student_enrollments' => 'protected_name'] as $table => $column) {
                    if (Schema::hasColumn($table, $column)) {
                        $sample = DB::table($table)->whereNotNull($column)->value($column);
                        if ($sample !== null) {
                            $encrypter->decryptString($sample);
                        }
                    }
                }
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function defaultAdministratorPasswordRetired(): bool
    {
        try {
            if (! Schema::hasTable('users')) {
                return true;
            }

            return DB::table('users')->where('role', 'admin')->whereNull('deleted_at')->pluck('password')
                ->every(fn ($hash) => ! password_verify('admin123', (string) $hash));
        } catch (Throwable) {
            return false;
        }
    }

    private function mlConnects(): bool
    {
        try {
            $response = Http::acceptJson()->withHeaders(['X-ML-API-Key' => (string) config('ml.api_token'),
                'X-ML-Admin-Token' => (string) config('ai_models.admin_token')])->timeout(10)
                ->get(rtrim((string) config('ml.endpoint'), '/').'/admin/health');

            return $response->successful() && $response->json('status') === 'ok';
        } catch (Throwable) {
            return false;
        }
    }
}
