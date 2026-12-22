<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');
        if (getenv('CAPTURE_ADVISER_PAGES')) {
            file_put_contents(storage_path('app/adviser-registration.html'), $response->getContent());
        }

        $response
            ->assertStatus(200)
            ->assertSee('login-page register-page', false)
            ->assertSee('login-playground-canvas', false)
            ->assertSee('login-form-panel register-form-panel', false)
            ->assertSee('login-motion-toggle', false)
            ->assertSee('name="role"', false)
            ->assertSee('name="section"', false);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'first_name' => 'Test',
            'middle_name' => 'Middle',
            'last_name' => 'User',
            'email' => 'test@example.com',
            'role' => 'teacher',
            'section' => 'Magalang',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status');
        $this->assertDatabaseHas('users', [
            'name' => 'Test Middle User',
            'email' => 'test@example.com',
            'role' => 'teacher',
            'section' => 'Magalang',
            'approval_status' => 'pending',
        ]);
    }

    public function test_registration_succeeds_with_database_queued_admin_email(): void
    {
        config([
            'queue.default' => 'database',
            'admin-notifications.registration_emails' => ['school.admin@gmail.com'],
        ]);
        User::factory()->admin()->create(['approval_status' => 'approved']);

        $this->post('/register', [
            'first_name' => 'Queue',
            'last_name' => 'Tester',
            'email' => 'queue.tester@example.com',
            'role' => 'teacher',
            'section' => 'Magalang',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseHas('users', ['email' => 'queue.tester@example.com']);
        $this->assertDatabaseHas('jobs', ['queue' => 'default']);
    }

    public function test_student_registration_redirects_to_the_login_screen(): void
    {
        \App\Models\StudentEnrollment::create(['student_number' => 'TEST-001', 'name' => 'Student User', 'section' => 'Masunurin']);
        $response = $this->post('/register', [
            'student_number' => 'TEST-001',
            'first_name' => 'Student',
            'middle_name' => '',
            'last_name' => 'User',
            'email' => 'student@example.com',
            'role' => 'student',
            'section' => 'Masunurin',
            'gender' => 'female',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status');
        $this->assertDatabaseHas('users', [
            'name' => 'Learner TEST-001',
            'email' => 'student@example.com',
            'role' => 'student',
            'section' => 'Masunurin',
            'gender' => 'female',
            'approval_status' => 'pending',
        ]);
        $student = User::where('email', 'student@example.com')->firstOrFail();
        $this->assertSame('Student User', \App\Models\StudentIdentity::find($student->id)->legal_name);
    }

    public function test_student_registration_requires_a_section(): void
    {
        $this->from('/register')->post('/register', [
            'first_name' => 'Student',
            'last_name' => 'Without Section',
            'email' => 'no.section@example.com',
            'role' => 'student',
            'gender' => 'male',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect('/register')->assertSessionHasErrors('section');

        $this->assertDatabaseMissing('users', ['email' => 'no.section@example.com']);
    }

    public function test_admin_role_can_not_be_self_registered(): void
    {
        $response = $this->from('/register')->post('/register', [
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin@example.com',
            'role' => 'admin',
            'section' => 'Admin-Section',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', [
            'email' => 'admin@example.com',
        ]);
    }

    public function test_teacher_registration_no_longer_requires_an_access_code(): void
    {
        $response = $this->post('/register', [
            'first_name' => 'Teacher',
            'last_name' => 'User',
            'email' => 'teacher@example.com',
            'role' => 'teacher',
            'section' => 'Matapat',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status');
        $this->assertDatabaseHas('users', [
            'name' => 'Teacher User',
            'email' => 'teacher@example.com',
            'section' => 'Matapat',
            'approval_status' => 'pending',
        ]);
    }
}
