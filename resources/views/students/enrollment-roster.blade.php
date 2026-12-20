<x-app-layout>
    <main class="mx-auto max-w-6xl space-y-6 px-4 py-8 sm:px-8">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div><h1 class="text-2xl font-bold">School Enrollment List</h1><p class="mt-2 text-sm">Enter school-issued Student IDs, full names and sections before students register. Approval is still required.</p></div>
            <a class="ui-button ui-button-secondary" href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('students.index') }}">Back to accounts</a>
        </header>
        @if(session('status'))<p role="status" class="rounded-lg bg-secondary-container/30 p-4">{{ session('status') }}</p>@endif
        @if($errors->any())<div role="alert" class="rounded-lg border border-error p-4"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('enrollment-roster.store') }}" class="grid gap-4 rounded-lg bg-surface-container-lowest p-6 shadow-sm sm:grid-cols-2">
            @csrf
            <label class="space-y-2"><span class="block font-bold">Student ID</span><input class="w-full rounded border-outline-variant" name="student_number" value="{{ old('student_number') }}" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9_-]*" required><small>Use the school's actual ID. Letters, numbers, hyphens and underscores are accepted.</small></label>
            <label class="space-y-2"><span class="block font-bold">Full name</span><input class="w-full rounded border-outline-variant" name="name" value="{{ old('name') }}" maxlength="255" required><small>Use first, middle (if any), then last name, matching the registration form.</small></label>
            <label class="space-y-2"><span class="block font-bold">Section</span><select class="w-full rounded border-outline-variant" name="section" required>@foreach($sections as $section)<option value="{{ $section }}" @selected(old('section') === $section)>{{ $section }}</option>@endforeach</select></label>
            <label class="space-y-2"><span class="block font-bold">Link existing account (optional)</span><select class="w-full rounded border-outline-variant" name="user_id"><option value="">Student has not registered yet</option>@foreach($existingStudents as $student)<option value="{{ $student->id }}" @selected((string) old('user_id') === (string) $student->id)>{{ $student->name }} · {{ \App\Support\StudentPrivacy::schoolName($student, auth()->user()) }} · {{ $student->section }}</option>@endforeach</select><small>Full names are shown only to authorized school staff here.</small></label>
            <div class="sm:col-span-2"><button type="submit" class="ui-button">Add enrollment record</button></div>
        </form>
        <section class="overflow-hidden rounded-lg bg-surface-container-lowest p-4 shadow-sm">
            <h2 class="mb-4 text-xl font-bold">Enrollment records</h2>
            <x-data-table-scroll label="School enrollment records">
                <table class="w-full min-w-[650px] text-left text-sm">
                    <thead><tr><th class="p-3">Student ID</th><th class="p-3">Full name</th><th class="p-3">Section</th><th class="p-3">Account status</th><th class="p-3">Action</th></tr></thead>
                    <tbody>@forelse($enrollments as $enrollment)<tr class="border-t border-outline-variant/20">
                        <td class="p-3 font-bold">{{ $enrollment->student_number }}</td><td class="p-3">{{ $enrollment->name }}</td><td class="p-3">{{ $enrollment->section }}</td>
                        <td class="p-3">{{ $enrollment->user ? ($enrollment->user->trashed() ? 'Account in Trash' : ucfirst($enrollment->user->approval_status)) : 'Not registered' }}</td>
                        <td class="p-3">@if(!$enrollment->user_id)<form method="POST" action="{{ route('enrollment-roster.destroy', $enrollment) }}" onsubmit="return confirm('Remove this unused enrollment record?')">@csrf @method('DELETE')<button type="submit" class="font-bold text-error">Remove</button></form>@else Registered @endif</td>
                    </tr>@empty<tr><td class="p-5" colspan="5">No school enrollment records yet.</td></tr>@endforelse</tbody>
                </table>
            </x-data-table-scroll>
            <div class="mt-4">{{ $enrollments->links() }}</div>
        </section>
    </main>
</x-app-layout>
