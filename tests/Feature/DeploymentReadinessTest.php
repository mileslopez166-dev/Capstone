<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DatabaseSnapshot;
use App\Support\DeploymentReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeploymentReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Keep maintenance files isolated from the developer's real application.
        $path = storage_path('framework/testing/deployment-'.Str::uuid());
        mkdir($path.'/framework', 0700, true);
        $this->app->useStoragePath($path);
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'app.url' => 'https://school.example.test', 'session.secure' => true,
            'session.driver' => 'database', 'cache.default' => 'file', 'queue.default' => 'database',
            'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.example.test', 'mail.from.address' => 'school@example.test',
            'ml.enabled' => true, 'ml.endpoint' => 'http://ml-api:8001',
            'ml.api_token' => str_repeat('a', 40), 'ai_models.admin_token' => str_repeat('b', 40)]);
        Http::preventStrayRequests();
        Http::fake(['http://ml-api:8001/admin/health' => Http::response(['status' => 'ok'])]);
    }

    public function test_release_check_accepts_complete_settings_without_printing_credentials(): void
    {
        $this->artisan('deployment:check', ['--schema' => true, '--services' => true])
            ->expectsOutputToContain('PASS: All application migrations applied')
            ->doesntExpectOutputToContain(str_repeat('a', 40))
            ->doesntExpectOutputToContain(str_repeat('b', 40))
            ->assertSuccessful();
        Http::assertSent(fn ($request) => $request->url() === 'http://ml-api:8001/admin/health'
            && $request->hasHeader('X-ML-API-Key', str_repeat('a', 40))
            && $request->hasHeader('X-ML-Admin-Token', str_repeat('b', 40)));
    }

    public function test_release_check_rejects_debug_logging_mail_and_weak_or_shared_keys(): void
    {
        config(['app.debug' => true, 'mail.default' => 'log', 'ml.api_token' => 'short', 'ai_models.admin_token' => 'short']);
        $this->artisan('deployment:check')->expectsOutputToContain('FAIL: Debug output disabled')
            ->expectsOutputToContain('FAIL: Configured delivery mailer')
            ->expectsOutputToContain('FAIL: ML service credentials configured')->assertFailed();
        config(['ml.api_token' => str_repeat('a', 40), 'ai_models.admin_token' => str_repeat('a', 40)]);
        $this->assertFalse(app(DeploymentReadiness::class)->checks()['ML service credentials configured']);
    }

    public function test_changed_key_is_detected_before_existing_encrypted_names_are_modified(): void
    {
        User::factory()->create(['student_number' => 'DEPLOY-001']);
        $ciphertext = DB::table('student_identities')->value('legal_name');
        config(['app.key' => 'base64:'.base64_encode(str_repeat('X', 32))]);
        $this->assertFalse(app(DeploymentReadiness::class)->checks()['Existing application key is usable']);
        $this->assertSame($ciphertext, DB::table('student_identities')->value('legal_name'));
    }

    public function test_a_legacy_default_admin_password_blocks_release_without_changing_the_account(): void
    {
        $admin = User::factory()->admin()->create(['password' => 'admin123']);
        $before = $admin->password;
        $this->assertFalse(app(DeploymentReadiness::class)->checks()['Legacy default administrator password retired']);
        $this->assertSame($before, $admin->fresh()->password);
    }

    public function test_service_authentication_failure_stops_release_checks(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['http://ml-api:8001/admin/health' => Http::response(['detail' => 'Invalid credentials'], 403)]);
        $this->artisan('deployment:check', ['--services' => true])
            ->expectsOutputToContain('FAIL: ML service authenticates both credentials')->assertFailed();
    }

    public function test_private_backup_failure_leaves_maintenance_enabled_and_aborts_release(): void
    {
        $this->mock(DatabaseSnapshot::class)->shouldReceive('create')->once()->andThrow(new \RuntimeException('Test backup failure'));
        $this->artisan('deployment:prepare')->expectsOutputToContain('Release preparation failed. Maintenance stays enabled; review the private server logs.')->assertFailed();
        $this->assertTrue($this->app->isDownForMaintenance());
    }

    public function test_migration_failure_keeps_maintenance_and_does_not_report_success(): void
    {
        $this->mock(DatabaseSnapshot::class)->shouldReceive('create')->once()->andReturn('test-private-snapshot.sql');
        Artisan::command('migrate {--force}', fn () => 1);
        $this->artisan('deployment:prepare')->assertFailed();
        $this->assertTrue($this->app->isDownForMaintenance());
    }

    public function test_pending_migration_makes_health_unavailable_without_running_it(): void
    {
        $migration = DB::table('migrations')->orderBy('id')->first();
        DB::table('migrations')->where('id', $migration->id)->delete();
        $this->assertFalse(app(DeploymentReadiness::class)->schemaIsCurrent());
        $this->getJson(route('system.health'))->assertStatus(503)->assertExactJson(['status' => 'unavailable']);
        $this->assertTrue(Schema::hasTable('users'));
    }

    public function test_successful_preparation_backs_up_before_migration_queries_and_leaves_web_to_resume(): void
    {
        $events = [];
        $this->mock(DatabaseSnapshot::class)->shouldReceive('create')->once()->andReturnUsing(function () use (&$events) {
            $events[] = 'backup';

            return 'test-private-snapshot.sql';
        });
        DB::listen(function ($query) use (&$events): void {
            if (str_contains($query->sql, 'migrations')) {
                $events[] = 'migration';
            }
        });
        $this->artisan('deployment:prepare')->assertSuccessful();
        $this->assertSame('backup', $events[0]);
        $this->assertContains('migration', $events);
        $this->assertTrue($this->app->isDownForMaintenance());
        $this->assertTrue(app(DeploymentReadiness::class)->schemaIsCurrent());
    }

    public function test_health_is_public_minimal_and_rejects_pending_schema_without_leaking_details(): void
    {
        $this->getJson(route('system.health'))->assertOk()->assertExactJson(['status' => 'ok'])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->mock(DeploymentReadiness::class)->shouldReceive('schemaIsCurrent')->andReturn(false);
        $this->getJson(route('system.health'))->assertStatus(503)->assertExactJson(['status' => 'unavailable']);
    }
}
