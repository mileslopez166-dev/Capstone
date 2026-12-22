<?php

namespace Tests\Feature;

use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifiedEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $changes = []): array
    {
        return array_merge([
            'student_number' => 'SCHOOL-001', 'first_name' => 'New', 'last_name' => 'Learner',
            'email' => 'new.learner@example.test', 'role' => 'student', 'section' => 'Magalang',
            'gender' => 'female', 'password' => 'password', 'password_confirmation' => 'password',
        ], $changes);
    }

    public function test_school_record_is_required_and_name_section_must_match(): void
    {
        StudentEnrollment::create(['student_number' => 'SCHOOL-001', 'name' => 'New Learner', 'section' => 'Magalang']);
        foreach ([['student_number' => 'UNKNOWN'], ['last_name' => 'Someone'], ['section' => 'Matapat'], ['student_number' => null]] as $changes) {
            $this->from('/register')->post('/register', $this->registration($changes))
                ->assertRedirect('/register')->assertSessionHasErrors('student_number');
        }
        $this->assertDatabaseMissing('users', ['email' => 'new.learner@example.test']);
        $this->assertNull(StudentEnrollment::first()->user_id);
    }

    public function test_matching_registration_claims_one_id_and_still_requires_approval(): void
    {
        $teacher = User::factory()->teacher()->create(['section' => 'Magalang']);
        $enrollment = StudentEnrollment::create(['student_number' => 'SCHOOL-001', 'name' => 'New Learner', 'section' => 'Magalang']);
        $this->post('/register', $this->registration(['student_number' => ' school-001 ']))->assertRedirect(route('login'))->assertSessionHasNoErrors();
        $student = User::where('email', 'new.learner@example.test')->firstOrFail();
        $this->assertSame('SCHOOL-001', $student->student_number);
        $this->assertSame('pending', $student->approval_status);
        $this->assertSame($student->id, $enrollment->fresh()->user_id);
        $this->assertGuest();
        $this->post('/register', $this->registration(['email' => 'second@example.test']))->assertSessionHasErrors('student_number');
        $this->actingAs($teacher)->post(route('students.enrollment.approve', $student))->assertRedirect(route('students.index'));
        $this->assertTrue($student->fresh()->isApproved());
    }

    public function test_teacher_manages_only_their_section_and_students_cannot_access_school_list(): void
    {
        $teacher = User::factory()->teacher()->create(['section' => 'Magalang']);
        $other = StudentEnrollment::create(['student_number' => 'OTHER-001', 'name' => 'Other Learner', 'section' => 'Matapat']);
        $response = $this->actingAs($teacher)->get(route('enrollment-roster.index'))->assertOk()->assertDontSeeText('OTHER-001');
        if (getenv('CAPTURE_ADVISER_PAGES')) {
            file_put_contents(storage_path('app/adviser-enrollment-roster.html'), $response->getContent());
        }
        $this->post(route('enrollment-roster.store'), ['student_number' => 'NEW-001', 'name' => 'Other Learner', 'section' => 'Matapat'])->assertForbidden();
        $this->delete(route('enrollment-roster.destroy', $other))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('enrollment-roster.index'))->assertForbidden();
    }

    public function test_staff_can_link_an_existing_account_without_recreating_or_disabling_it(): void
    {
        $teacher = User::factory()->teacher()->create(['section' => 'Magalang']);
        $student = User::factory()->create(['name' => 'Existing Learner', 'section' => 'Magalang']);
        $this->actingAs($teacher)->post(route('enrollment-roster.store'), [
            'student_number' => 'LEGACY-001', 'name' => $student->name, 'section' => 'Magalang', 'user_id' => $student->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('LEGACY-001', $student->fresh()->student_number);
        $this->assertTrue($student->fresh()->isApproved());
        $this->assertDatabaseHas('student_enrollments', ['student_number' => 'LEGACY-001', 'user_id' => $student->id]);
        $this->delete(route('enrollment-roster.destroy', StudentEnrollment::first()))->assertStatus(422);
        $this->actingAs($student->fresh())->get(route('profile.edit'))->assertOk()->assertSeeText('LEGACY-001');
    }

    public function test_staff_can_add_and_correct_an_unused_record_and_admin_can_manage_all_sections(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('enrollment-roster.index'))->assertOk();
        $this->post(route('enrollment-roster.store'), ['student_number' => 'roster-001', 'name' => 'Roster Learner', 'section' => 'Matapat'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $enrollment = StudentEnrollment::firstOrFail();
        $this->assertSame('ROSTER-001', $enrollment->student_number);
        $this->delete(route('enrollment-roster.destroy', $enrollment))->assertRedirect();
        $this->assertDatabaseMissing('student_enrollments', ['id' => $enrollment->id]);
    }

    public function test_admin_can_create_a_student_with_verified_school_identity(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.users.store'), $this->registration(['approval_status' => 'approved']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $student = User::where('student_number', 'SCHOOL-001')->firstOrFail();
        $this->assertTrue($student->isApproved());
        $this->assertDatabaseHas('student_enrollments', ['student_number' => 'SCHOOL-001', 'user_id' => $student->id]);
    }

    public function test_linked_roster_follows_authorized_name_and_section_changes(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create(['name' => 'Original Learner', 'section' => 'Magalang', 'student_number' => 'MOVE-001']);
        $enrollment = StudentEnrollment::create(['name' => $student->name, 'section' => $student->section, 'student_number' => $student->student_number, 'user_id' => $student->id]);
        $this->actingAs($admin)->patch(route('admin.users.update', $student), [
            'name' => 'Updated Learner', 'section' => 'Matapat', 'role' => 'student', 'approval_status' => 'approved',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Updated Learner', $enrollment->fresh()->name);
        $this->assertSame('Matapat', $enrollment->fresh()->section);
        $this->assertSame('MOVE-001', $student->fresh()->student_number);
    }
}
