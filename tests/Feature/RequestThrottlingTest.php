<?php

namespace Tests\Feature;

use App\Http\Middleware\ThrottleWriteRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RequestThrottlingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->group(function (): void {
            Route::match(['GET', 'POST', 'PATCH', 'DELETE'], '/_test/write-limit/{record?}', fn () => response()->json(['saved' => true]))->name('test.write-limit');
            Route::post('/_test/autosave', fn () => response()->json(['saved' => true]))->name('test.progress');
            Route::post('/_test/submit', fn () => response()->json(['saved' => true]))->name('test.submit');
            Route::post('/_test/strict-limit', fn () => response()->json(['saved' => true]))->middleware('throttle:2,1')->name('test.strict');
        });
    }

    public function test_every_application_post_route_has_rate_limiting(): void
    {
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! in_array('POST', $route->methods(), true) || str_starts_with($route->uri(), '_test/')) {
                continue;
            }
            $middleware = app('router')->gatherRouteMiddleware($route);
            $limited = collect($middleware)->contains(fn ($entry) => $entry === ThrottleWriteRequests::class
                || str_starts_with($entry, 'Illuminate\\Routing\\Middleware\\ThrottleRequests:'));
            $this->assertTrue($limited, 'Missing POST rate limit: '.$route->uri());
            $checked++;
        }
        $this->assertGreaterThan(40, $checked);
    }

    public function test_write_limits_cannot_be_bypassed_by_changing_record_ids_and_expire(): void
    {
        config(['request_limits.default_per_minute' => 3]);
        foreach (range(1, 3) as $record) {
            $this->postJson('/_test/write-limit/'.$record)->assertOk();
        }
        $this->postJson('/_test/write-limit/999')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->travel(61)->seconds();
        $this->postJson('/_test/write-limit/999')->assertOk();
    }

    public function test_get_requests_do_not_consume_the_write_limit_and_other_write_verbs_do(): void
    {
        config(['request_limits.default_per_minute' => 2]);
        foreach (range(1, 4) as $ignored) {
            $this->getJson('/_test/write-limit')->assertOk();
        }
        $this->patchJson('/_test/write-limit')->assertOk();
        $this->deleteJson('/_test/write-limit')->assertOk();
        $this->postJson('/_test/write-limit')->assertTooManyRequests();
    }

    public function test_students_sharing_one_ip_have_independent_limits(): void
    {
        config(['request_limits.default_per_minute' => 2]);
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->actingAs($first)->postJson('/_test/write-limit')->assertOk();
        $this->postJson('/_test/write-limit')->assertOk();
        $this->postJson('/_test/write-limit')->assertTooManyRequests();
        $this->actingAs($second)->postJson('/_test/write-limit')->assertOk();
    }

    public function test_autosaves_have_room_for_normal_activity_and_existing_stricter_limits_apply(): void
    {
        config(['request_limits.default_per_minute' => 3, 'request_limits.autosave_per_minute' => 5, 'request_limits.submission_per_minute' => 2]);
        foreach (range(1, 5) as $ignored) {
            $this->postJson('/_test/autosave')->assertOk();
        }
        $this->postJson('/_test/autosave')->assertTooManyRequests();
        $this->postJson('/_test/strict-limit')->assertOk();
        $this->postJson('/_test/strict-limit')->assertOk();
        $this->postJson('/_test/strict-limit')->assertTooManyRequests();
        $this->postJson('/_test/submit')->assertOk();
        $this->postJson('/_test/submit')->assertOk();
        $this->postJson('/_test/submit')->assertTooManyRequests();
    }

    public function test_reset_requests_are_limited_by_normalized_email_even_when_ip_changes(): void
    {
        Notification::fake();
        $student = User::factory()->create(['email' => 'learner@example.test']);
        foreach (range(1, 3) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$attempt])
                ->post('/forgot-password', ['email' => $attempt === 1 ? $student->email : 'LEARNER@example.test'])->assertRedirect();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99'])
            ->post('/forgot-password', ['email' => $student->email])->assertTooManyRequests()->assertHeader('Retry-After');
        Notification::assertCount(1);
    }

    public function test_login_has_an_account_limit_in_addition_to_failed_login_and_ip_limits(): void
    {
        config(['request_limits.login_per_email_per_minute' => 2]);
        foreach (range(1, 2) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$attempt])
                ->post('/login', ['email' => 'learner@example.test', 'password' => 'wrong-password'])->assertRedirect();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99'])
            ->post('/login', ['email' => 'LEARNER@example.test', 'password' => 'wrong-password'])->assertTooManyRequests();
    }
}
