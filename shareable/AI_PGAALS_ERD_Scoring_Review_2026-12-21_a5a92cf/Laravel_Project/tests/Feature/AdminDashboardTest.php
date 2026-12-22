<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_displays_live_metrics(): void
    {
        $admin = User::factory()->admin()->create([
            'name' => 'System Administrator',
            'email' => 'admin@example.com',
        ]);

        User::factory()->teacher()->create();
        User::factory()->count(2)->create();

        Assessment::query()->create([
            'created_by' => $admin->id,
            'status' => 'published',
            'subject' => 'literacy',
            'title' => 'Reading Checkpoint',
        ]);

        DB::table('sessions')->insert([
            'id' => 'session-admin-1',
            'user_id' => $admin->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => 'test',
            'last_activity' => now()->timestamp,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Admin Overview');
        $response->assertSee('Verified Accounts');
        $response->assertSee('Active Sessions');
        $response->assertSee('Published Assessments');
        $response->assertSee('System Administrator');
        $response->assertSee('4');
    }

    public function test_non_admin_users_can_not_access_the_admin_dashboard(): void
    {
        $student = User::factory()->create();

        $this->actingAs($student)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_can_create_a_user_from_user_management(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'first_name' => 'Created',
            'middle_name' => 'Middle',
            'last_name' => 'Teacher',
            'email' => 'created.teacher@example.com',
            'role' => 'teacher',
            'section' => 'Magalang',
            'approval_status' => 'approved',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect(route('admin.dashboard').'#user-management');
        $this->assertDatabaseHas('users', [
            'name' => 'Created Middle Teacher',
            'email' => 'created.teacher@example.com',
            'role' => 'teacher',
            'section' => 'Magalang',
            'approval_status' => 'approved',
            'approved_by' => $admin->id,
        ]);
    }

    public function test_admin_can_create_a_student_with_avatar_style(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'student_number' => 'ADMIN-001',
            'first_name' => 'Created',
            'middle_name' => '',
            'last_name' => 'Student',
            'email' => 'created.student@example.com',
            'role' => 'student',
            'section' => 'Magalang',
            'gender' => 'male',
            'approval_status' => 'approved',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect(route('admin.dashboard').'#user-management');
        $this->assertDatabaseHas('users', [
            'name' => 'Learner ADMIN-001',
            'email' => 'created.student@example.com',
            'role' => 'student',
            'gender' => 'male',
            'approval_status' => 'approved',
        ]);
    }

    public function test_admin_create_user_only_accepts_student_or_teacher_roles(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'first_name' => 'Another',
                'last_name' => 'Administrator',
                'email' => 'another.admin@example.com',
                'role' => 'admin',
                'section' => 'Magalang',
                'approval_status' => 'approved',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'another.admin@example.com']);
    }

    public function test_admin_can_empty_trash_without_hitting_user_delete_route(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create([
            'email' => 'trashed.teacher@example.com',
        ]);
        $student = User::factory()->create([
            'email' => 'trashed.student@example.com',
        ]);
        $student->createToken('trash-test');
        $student->updatePushSubscription('https://push.example.test/trashed-student', 'public-key', 'auth-token');
        DB::table('sessions')->insert([
            'id' => 'trashed-student-session',
            'user_id' => $student->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => 'test',
            'last_activity' => now()->timestamp,
        ]);

        $teacher->delete();
        $student->delete();

        $response = $this->actingAs($admin)->delete(route('admin.users.trash.empty'));

        $response->assertRedirect(route('admin.users.trash'));
        $response->assertSessionHas('status', 'All trashed users have been permanently deleted.');
        $this->assertDatabaseMissing('users', ['email' => 'trashed.teacher@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'trashed.student@example.com']);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $student->id, 'tokenable_type' => User::class]);
        $this->assertDatabaseMissing((string) config('webpush.table_name'), ['subscribable_id' => $student->id, 'subscribable_type' => User::class]);
        $this->assertDatabaseMissing('sessions', ['user_id' => $student->id]);
    }

    public function test_empty_trash_keeps_a_failed_account_without_returning_a_server_error(): void
    {
        $admin = User::factory()->admin()->create();
        $deletable = User::factory()->create(['email' => 'deletable@example.com']);
        $blocked = User::factory()->create(['email' => 'blocked@example.com']);
        $deletable->delete();
        $blocked->delete();
        User::deleting(function (User $user): void {
            if ($user->email === 'blocked@example.com' && $user->isForceDeleting()) {
                throw new \RuntimeException('Simulated legacy account constraint.');
            }
        });

        $this->actingAs($admin)
            ->delete(route('admin.users.trash.empty'))
            ->assertRedirect(route('admin.users.trash'))
            ->assertSessionHas('status', '1 trashed user was permanently deleted. 1 account could not be deleted and remains in Trash.');

        $this->assertDatabaseMissing('users', ['email' => 'deletable@example.com']);
        $this->assertSoftDeleted('users', ['email' => 'blocked@example.com']);
    }

    public function test_admin_can_view_a_deleted_user_in_trash(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create([
            'name' => 'Deleted Student',
            'email' => 'deleted.student@example.com',
            'section' => 'Magalang',
        ]);
        $student->delete();

        $this->actingAs($admin)
            ->get(route('admin.users.trash'))
            ->assertOk()
            ->assertSee('Deleted Student')
            ->assertSee('deleted.student@example.com')
            ->assertSee(route('admin.users.restore', $student->id), false)
            ->assertSee(route('admin.users.force-delete', $student->id), false);
    }

    public function test_deleting_a_user_returns_to_a_working_user_management_page(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create(['name' => 'Deleted Student']);

        $this->actingAs($admin)
            ->followingRedirects()
            ->delete(route('admin.users.destroy', $student))
            ->assertOk()
            ->assertSee('User Management')
            ->assertSee('Deleted Student has been deleted.');
    }

    public function test_deleting_a_teacher_removes_their_assessments_and_scores(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create();
        $assessment = Assessment::query()->create([
            'created_by' => $teacher->id,
            'title' => 'Teacher Owned Assessment',
            'subject' => 'literacy',
            'status' => 'published',
        ]);
        $submission = AssessmentSubmission::query()->create([
            'assessment_id' => $assessment->id,
            'user_id' => $student->id,
            'answers' => [],
            'correct_count' => 1,
            'question_count' => 1,
            'points' => 50,
            'possible_points' => 50,
            'submitted_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $teacher))
            ->assertRedirect(route('admin.dashboard').'#user-management');

        $this->assertSoftDeleted('users', ['id' => $teacher->id]);
        $this->assertDatabaseMissing('assessments', ['id' => $assessment->id]);
        $this->assertDatabaseMissing('assessment_submissions', ['id' => $submission->id]);
    }

    public function test_admin_can_bulk_delete_student_and_teacher_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create();
        $assessment = Assessment::query()->create([
            'created_by' => $teacher->id,
            'title' => 'Bulk Delete Assessment',
            'subject' => 'literacy',
            'status' => 'published',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.users.bulk-destroy'), [
                'user_ids' => [$teacher->id, $student->id],
            ])
            ->assertRedirect(route('admin.dashboard').'#user-management')
            ->assertSessionHas('status', '2 accounts have been moved to Trash.');

        $this->assertSoftDeleted('users', ['id' => $teacher->id]);
        $this->assertSoftDeleted('users', ['id' => $student->id]);
        $this->assertDatabaseMissing('assessments', ['id' => $assessment->id]);
    }

    public function test_bulk_delete_skips_administrator_accounts(): void
    {
        config(['auth.bootstrap_admin.email' => 'admin@aipgaals.com']);
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $systemAdmin = $this->systemAdministratorAccount();
        $student = User::factory()->create();

        $this->actingAs($admin)
            ->delete(route('admin.users.bulk-destroy'), [
                'user_ids' => [$admin->id, $otherAdmin->id, $systemAdmin->id, $student->id],
            ])
            ->assertRedirect(route('admin.dashboard').'#user-management')
            ->assertSessionHas('status', '1 account has been moved to Trash. 3 protected or unavailable accounts were skipped.');

        $this->assertFalse($admin->fresh()->trashed());
        $this->assertFalse($otherAdmin->fresh()->trashed());
        $this->assertFalse($systemAdmin->fresh()->trashed());
        $this->assertTrue($student->fresh()->trashed());
    }

    public function test_non_admin_cannot_bulk_delete_accounts(): void
    {
        $student = User::factory()->create();
        $otherStudent = User::factory()->create();

        $this->actingAs($student)
            ->delete(route('admin.users.bulk-destroy'), ['user_ids' => [$otherStudent->id]])
            ->assertForbidden();

        $this->assertFalse($otherStudent->fresh()->trashed());
    }

    public function test_user_management_shows_bulk_selection_controls_only_for_deletable_accounts(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Protected Admin']);
        $student = User::factory()->create(['name' => 'Selectable Student']);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('select-all-managed-users')
            ->assertSee('bulk-delete-users-form')
            ->assertSee('Select Selectable Student for deletion')
            ->assertDontSee('Select Protected Admin for deletion');
    }

    public function test_admin_password_is_required_to_reset_an_account_password(): void
    {
        $admin = User::factory()->admin()->create(['password' => 'admin-secret']);
        $student = User::factory()->create(['password' => 'student-original']);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $student), [
                'name' => $student->name,
                'role' => 'student',
                'section' => 'Magalang',
                'gender' => 'male',
                'approval_status' => 'approved',
                'password' => 'student-replacement',
                'password_confirmation' => 'student-replacement',
            ])
            ->assertSessionHasErrors('admin_password');

        $this->assertTrue(Hash::check('student-original', $student->fresh()->password));
        $this->assertFalse(Hash::check('student-replacement', $student->fresh()->password));
    }

    public function test_incorrect_admin_password_can_not_reset_an_account_password(): void
    {
        $admin = User::factory()->admin()->create(['password' => 'admin-secret']);
        $student = User::factory()->create(['password' => 'student-original']);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $student), [
                'name' => $student->name,
                'role' => 'student',
                'section' => 'Magalang',
                'gender' => 'male',
                'approval_status' => 'approved',
                'password' => 'student-replacement',
                'password_confirmation' => 'student-replacement',
                'admin_password' => 'wrong-admin-password',
            ])
            ->assertSessionHasErrors('admin_password');

        $this->assertTrue(Hash::check('student-original', $student->fresh()->password));
    }

    public function test_admin_can_reset_an_account_password_after_confirming_their_password(): void
    {
        $admin = User::factory()->admin()->create(['password' => 'admin-secret']);
        $student = User::factory()->create(['password' => 'student-original']);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $student), [
                'name' => $student->name,
                'role' => 'student',
                'section' => 'Magalang',
                'gender' => 'male',
                'approval_status' => 'approved',
                'password' => 'student-replacement',
                'password_confirmation' => 'student-replacement',
                'admin_password' => 'admin-secret',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.dashboard').'#user-management');

        $this->assertTrue(Hash::check('student-replacement', $student->fresh()->password));
    }

    public function test_system_administrator_is_marked_as_fixed_on_user_management_dashboard(): void
    {
        config(['auth.bootstrap_admin.email' => 'admin@aipgaals.com']);

        $admin = User::factory()->admin()->create();
        $this->systemAdministratorAccount([
            'name' => 'System Administrator',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Fixed System User');
    }

    public function test_system_administrator_profile_can_not_be_updated(): void
    {
        config(['auth.bootstrap_admin.email' => 'admin@aipgaals.com']);

        $admin = User::factory()->admin()->create();
        $systemAdmin = $this->systemAdministratorAccount([
            'name' => 'System Administrator',
            'section' => 'Admin-Office',
            'approval_status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $systemAdmin), [
                'name' => 'Changed Administrator',
                'role' => 'student',
                'section' => 'Magalang',
                'approval_status' => 'pending',
            ])
            ->assertRedirect(route('admin.dashboard').'#user-management');

        $this->assertDatabaseHas('users', [
            'id' => $systemAdmin->id,
            'name' => 'System Administrator',
            'role' => 'admin',
            'section' => 'Admin-Office',
            'approval_status' => 'approved',
        ]);
    }

    public function test_system_administrator_can_not_be_deleted(): void
    {
        config(['auth.bootstrap_admin.email' => 'admin@aipgaals.com']);

        $admin = User::factory()->admin()->create();
        $systemAdmin = $this->systemAdministratorAccount();

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $systemAdmin))
            ->assertRedirect(route('admin.dashboard').'#user-management');

        $this->assertFalse($systemAdmin->fresh()->trashed());
    }

    private function systemAdministratorAccount(array $attributes = []): User
    {
        $systemAdmin = User::withTrashed()->where('email', 'admin@aipgaals.com')->first();

        if (! $systemAdmin) {
            return User::factory()->admin()->create([
                'name' => 'System Administrator',
                'email' => 'admin@aipgaals.com',
                ...$attributes,
            ]);
        }

        if ($systemAdmin->trashed()) {
            $systemAdmin->restore();
        }

        $systemAdmin->forceFill([
            'role' => 'admin',
            ...$attributes,
        ])->save();

        return $systemAdmin;
    }

    public function test_admin_search_routes_role_queries_to_user_management(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.search', ['q' => 'student']))
            ->assertRedirect(route('admin.dashboard', ['role' => 'student']).'#user-management');
    }

    public function test_admin_search_routes_token_queries_to_token_requests(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.search', ['q' => 'token request']))
            ->assertRedirect(route('admin.token-requests.index', ['search' => 'token request']));
    }

    public function test_admin_dashboard_search_shows_possible_options(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create([
            'name' => 'Miles Lopez',
            'email' => 'miles.student@example.com',
            'role' => 'student',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('admin-search-suggestions')
            ->assertSee('Token Requests')
            ->assertSee('Miles Lopez')
            ->assertSee('miles.student@example.com');
    }
}
