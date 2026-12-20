<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertDontSeeText('Automatic dashboard routing');
        $response->assertDontSee('name="role"', false);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->teacher()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('teacher.dashboard'));
    }

    public function test_students_are_redirected_to_the_student_dashboard_after_login(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('student.dashboard'));
    }

    public function test_admins_are_redirected_to_the_admin_dashboard_after_login(): void
    {
        $user = User::factory()->admin()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('admin.dashboard'));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_login_screen_does_not_require_role_selection(): void
    {
        $user = User::factory()->teacher()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('teacher.dashboard'));
    }

    public function test_legacy_accounts_with_missing_roles_use_the_default_student_dashboard(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => ''])->save();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('student.dashboard'));
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_pending_teachers_can_not_log_in_until_approved(): void
    {
        $user = User::factory()->teacher()->pendingApproval()->create();

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_pending_students_can_not_log_in_until_approved(): void
    {
        $user = User::factory()->pendingApproval()->create();

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_login_bootstraps_an_explicitly_configured_admin_when_missing(): void
    {
        config(['auth.bootstrap_admin.enabled' => true, 'auth.bootstrap_admin.email' => 'admin@aipgaals.com',
            'auth.bootstrap_admin.password' => 'unit-test-bootstrap-password']);
        User::withTrashed()->where('email', 'admin@aipgaals.com')->forceDelete();

        $this->assertDatabaseMissing('users', [
            'email' => 'admin@aipgaals.com',
        ]);

        $response = $this->post('/login', [
            'email' => 'admin@aipgaals.com',
            'password' => 'unit-test-bootstrap-password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('admin.dashboard'));
        $this->assertDatabaseHas('users', [
            'email' => 'admin@aipgaals.com',
            'role' => 'admin',
            'approval_status' => 'approved',
        ]);
    }

    public function test_bootstrap_never_invents_a_default_password(): void
    {
        config(['auth.bootstrap_admin.enabled' => true, 'auth.bootstrap_admin.email' => 'bootstrap@example.test',
            'auth.bootstrap_admin.password' => null]);
        app(\App\Support\AdminAccountBootstrapper::class)->ensureExists();
        $this->assertDatabaseMissing('users', ['email' => 'bootstrap@example.test']);
    }

    public function test_production_bootstrap_rejects_a_short_password(): void
    {
        $this->app['env'] = 'production';
        config(['auth.bootstrap_admin.enabled' => true, 'auth.bootstrap_admin.email' => 'bootstrap@example.test',
            'auth.bootstrap_admin.password' => 'short']);
        app(\App\Support\AdminAccountBootstrapper::class)->ensureExists();
        $this->assertDatabaseMissing('users', ['email' => 'bootstrap@example.test']);
    }

    public function test_authenticated_users_are_redirected_away_from_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/login');

        $response->assertRedirect(route('student.dashboard'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    }
}
