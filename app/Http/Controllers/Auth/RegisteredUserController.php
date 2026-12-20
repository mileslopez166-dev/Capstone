<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\NotificationSender;
use App\Support\SectionCatalog;
use App\Support\StudentEnrollmentRegistration;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['student_number' => $request->input('role') === 'student'
            ? StudentEnrollmentRegistration::normalize($request->input('student_number')) : null]);
        $request->validate([
            'student_number' => $request->input('role') === 'student' ? StudentEnrollmentRegistration::rules() : ['nullable'],
            'first_name' => ['required', 'string', 'max:100', 'not_regex:/\d/'],
            'middle_name' => ['nullable', 'string', 'max:100', 'not_regex:/\d/'],
            'last_name' => ['required', 'string', 'max:100', 'not_regex:/\d/'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'role' => ['required', 'string', 'in:student,teacher'],
            'section' => ['required', 'string', Rule::in(SectionCatalog::labels())],
            'gender' => ['required_if:role,student', 'nullable', 'string', Rule::in(['male', 'female'])],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'first_name.not_regex' => 'The first name must not contain numbers.',
            'middle_name.not_regex' => 'The middle name must not contain numbers.',
            'last_name.not_regex' => 'The last name must not contain numbers.',
            'section.required' => 'Please choose your section.',
            'gender.required_if' => 'Please choose the student avatar style.',
        ]);

        $selectedRole = $request->role;
        $requiresApproval = in_array($selectedRole, ['student', 'teacher'], true);
        $roleLabel = ucfirst($selectedRole);
        $fullName = collect([
            $request->first_name,
            $request->middle_name,
            $request->last_name,
        ])
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->implode(' ');

        $attributes = [
            'name' => $fullName,
            'email' => $request->email,
            'role' => $selectedRole,
            'section' => $request->section,
            'gender' => $selectedRole === 'student' ? $request->gender : null,
            'teacher_token' => null,
            'approval_status' => $requiresApproval ? 'pending' : 'approved',
            'approved_at' => $requiresApproval ? null : now(),
            'password' => $request->password,
        ];
        $user = $selectedRole === 'student'
            ? StudentEnrollmentRegistration::create([...$attributes, 'student_number' => $request->student_number])
            : User::create($attributes);

        event(new Registered($user));

        NotificationSender::notifyAdminsAboutRegistration($user);
        NotificationSender::notifyTeachersAboutEnrollmentRequest($user);

        $statusMessage = match ($selectedRole) {
            'student' => "{$roleLabel} account request submitted. A teacher from your section or an administrator will review it.",
            'teacher' => "{$roleLabel} account request submitted. Please wait for an administrator to approve your access.",
            default => 'Account created successfully. Please log in to continue.',
        };

        return redirect()->route('login')->with('status', $statusMessage);
    }
}
