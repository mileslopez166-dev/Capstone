<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Support\SectionCatalog;
use App\Support\StudentEnrollmentRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EnrollmentRosterController extends Controller
{
    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()?->isApproved()
            && ($request->user()->isAdmin() || $request->user()->isTeacher()), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeStaff($request);

        return view('students.enrollment-roster', [
            'enrollments' => StudentEnrollment::with('user')
                ->when(! $request->user()->isAdmin(), fn ($query) => $query->where('section', $request->user()->section ?? ''))
                ->orderBy('section')->orderBy('student_number')->paginate(30),
            'sections' => $request->user()->isAdmin() ? SectionCatalog::labels() : array_filter([$request->user()->section]),
            'existingStudents' => User::where('role', 'student')->whereNull('student_number')
                ->when(! $request->user()->isAdmin(), fn ($query) => $query->where('section', $request->user()->section ?? ''))
                ->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeStaff($request);
        $request->merge(['student_number' => StudentEnrollmentRegistration::normalize($request->input('student_number'))]);
        $data = $request->validate([
            'student_number' => [...StudentEnrollmentRegistration::rules(), 'unique:student_enrollments,student_number'],
            'name' => ['required', 'string', 'max:255'],
            'section' => ['required', Rule::in(SectionCatalog::labels())],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        abort_unless($request->user()->isAdmin() || $request->user()->section === $data['section'], 403);
        DB::transaction(function () use ($request, $data): void {
            if (! empty($data['user_id'])) {
                $student = User::whereKey($data['user_id'])->lockForUpdate()->firstOrFail();
                abort_unless($student->isStudent() && $student->student_number === null
                    && $student->section === $data['section'] && \App\Support\StudentPrivacy::schoolName($student, $request->user()) === $data['name'], 422,
                    'Choose an existing student without a Student ID and match their full name and section.');
                $student->update(['student_number' => $data['student_number']]);
            }
            StudentEnrollment::create([...$data, 'created_by' => $request->user()->id]);
        });

        return back()->with('status', ! empty($data['user_id'])
            ? 'Student ID linked to the existing account.'
            : 'Enrollment record added. The student can now register with these details.');
    }

    public function destroy(Request $request, StudentEnrollment $enrollment)
    {
        $this->authorizeStaff($request);
        abort_unless($request->user()->isAdmin() || $request->user()->section === $enrollment->section, 403);
        DB::transaction(function () use ($enrollment): void {
            $locked = StudentEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->user_id !== null, 422, 'A registered student record cannot be removed here.');
            $locked->delete();
        });

        return back()->with('status', 'Unused enrollment record removed.');
    }
}
