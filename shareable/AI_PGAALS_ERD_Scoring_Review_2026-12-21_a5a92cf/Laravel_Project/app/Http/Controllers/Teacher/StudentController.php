<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\NotificationSender;
use App\Support\SectionCatalog;
use App\Support\StudentEnrollmentRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;

class StudentController extends Controller
{
    public function create(Request $request): \Illuminate\View\View
    {
        abort_unless($request->user()?->isTeacher(), 403);

        return view('students.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $teacher = $request->user();

        abort_unless($teacher?->isTeacher(), 403);

        $request->merge(['student_number' => StudentEnrollmentRegistration::normalize($request->input('student_number'))]);
        $validated = $request->validate([
            'student_number' => StudentEnrollmentRegistration::rules(),
            'first_name' => ['required', 'string', 'max:100', 'not_regex:/\d/'],
            'middle_name' => ['nullable', 'string', 'max:100', 'not_regex:/\d/'],
            'last_name' => ['required', 'string', 'max:100', 'not_regex:/\d/'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'section' => [filled($teacher->section) ? 'nullable' : 'required', 'string', Rule::in(SectionCatalog::labels())],
            'gender' => ['required', 'string', Rule::in(['male', 'female'])],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'first_name.not_regex' => 'The first name must not contain numbers.',
            'middle_name.not_regex' => 'The middle name must not contain numbers.',
            'last_name.not_regex' => 'The last name must not contain numbers.',
        ]);

        $fullName = collect([
            $validated['first_name'],
            $validated['middle_name'] ?? null,
            $validated['last_name'],
        ])
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->implode(' ');

        $section = filled($validated['section'] ?? null)
            ? $validated['section']
            : $teacher->section;

        $student = StudentEnrollmentRegistration::create([
            'student_number' => $validated['student_number'],
            'name' => $fullName,
            'email' => $validated['email'],
            'role' => 'student',
            'section' => $section,
            'gender' => $validated['gender'],
            'teacher_token' => null,
            'approval_status' => 'approved',
            'approved_at' => now(),
            'approved_by' => $teacher->id,
            'password' => $validated['password'],
        ], $teacher);

        NotificationSender::notifyStudentEnrolled($student, $teacher);

        return redirect()
            ->route('students.index')
            ->with('status', "{$student->name}'s student account has been created.");
    }

    public function approveEnrollment(Request $request, User $student): RedirectResponse
    {
        $teacher = $request->user();

        abort_unless($teacher?->isTeacher() && $teacher->isApproved(), 403);
        abort_unless(filled($teacher->section), 403, 'Your teacher account needs an assigned section.');

        $approved = User::query()
            ->whereKey($student->id)
            ->where('role', 'student')
            ->where('approval_status', 'pending')
            ->where('section', $teacher->section)
            ->update([
                'approval_status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $teacher->id,
            ]);

        abort_unless($approved === 1, 404);

        $student->refresh();
        NotificationSender::notifyStudentEnrollmentApproved($student, $teacher);

        return redirect()
            ->route('students.index')
            ->with('status', "{$student->name} has been accepted into {$teacher->section}.");
    }

    public function declineEnrollment(Request $request, User $student): RedirectResponse
    {
        $teacher = $request->user();

        abort_unless($teacher?->isTeacher() && $teacher->isApproved(), 403);
        abort_unless(filled($teacher->section), 403, 'Your teacher account needs an assigned section.');

        $declined = User::query()
            ->whereKey($student->id)
            ->where('role', 'student')
            ->where('approval_status', 'pending')
            ->where('section', $teacher->section)
            ->update([
                'approval_status' => 'rejected',
                'approved_at' => null,
                'approved_by' => $teacher->id,
            ]);

        abort_unless($declined === 1, 404);

        return redirect()
            ->route('students.index')
            ->with('status', "{$student->name}'s enrollment request has been declined.");
    }
}
