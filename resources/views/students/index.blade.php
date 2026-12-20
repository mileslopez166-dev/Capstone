<x-app-layout>
    @php
        $teacher = Auth::user();
        $teacherName = $teacher->name;
        $teacherInitials = collect(explode(' ', $teacherName))
            ->filter()
            ->take(2)
            ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
            ->implode('');
    @endphp

    <div class="min-h-screen bg-background">
        <div class="flex min-h-screen">
            <x-teacher-sidebar :teacher-name="$teacherName" :teacher-initials="$teacherInitials" active="students" />

            <main class="min-h-screen flex-1 lg:ml-72">
                <x-teacher-topbar :teacher-name="$teacherName" :teacher-initials="$teacherInitials" search-placeholder="Search student accounts..." />

                <div class="mx-auto max-w-7xl space-y-8 p-5 sm:p-8">
                    <section class="teacher-workspace-heading flex flex-col justify-between gap-4 md:flex-row md:items-end">
                        <div>
                            <h1 class="font-headline text-4xl font-extrabold tracking-tight text-on-surface">Student List</h1>
                            <p class="mt-2 text-on-surface-variant">Student accounts and assessment progress.</p>
                        </div>
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                            <div class="rounded-lg bg-surface-container-low px-5 py-4">
                                <p class="text-xs font-bold uppercase tracking-widest text-on-surface-variant">Student Accounts</p>
                                <p class="mt-2 font-headline text-3xl font-black text-primary">{{ $students->count() }}</p>
                            </div>
                            <a class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-5 py-3 text-sm font-bold text-on-primary shadow-lg shadow-primary/20 transition-colors hover:bg-primary-dim" href="{{ route('students.create') }}">
                                <span class="material-symbols-outlined text-lg">person_add</span>
                                Add Student
                            </a>
                        </div>
                    </section>

                    @if (session('status'))
                        <div class="rounded-lg border border-secondary/20 bg-secondary-container/30 px-4 py-3 text-sm font-medium text-on-surface">
                            {{ session('status') }}
                        </div>
                    @endif

                    <section class="overflow-hidden rounded-lg bg-surface-container-lowest shadow-[0_20px_40px_rgba(0,0,0,0.03)]" aria-labelledby="enrollment-requests-title">
                        <div class="flex flex-col gap-3 border-b border-outline-variant/10 p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8">
                            <div>
                                <h2 id="enrollment-requests-title" class="font-headline text-xl font-extrabold text-on-surface">Enrollment Requests</h2>
                                <a class="mt-2 inline-block font-bold text-primary" href="{{ route('enrollment-roster.index') }}">Manage school enrollment list</a>
                                <p class="mt-2 text-sm text-on-surface-variant">Students waiting to join {{ $teacher->section ?: 'your assigned section' }}.</p>
                            </div>
                            <span class="inline-flex w-fit items-center gap-2 rounded-full bg-primary-container/30 px-3 py-1 text-xs font-bold text-primary">
                                <span class="material-symbols-outlined text-base">pending_actions</span>
                                {{ $pendingStudents->count() }} pending
                            </span>
                        </div>

                        @if ($pendingStudents->isEmpty())
                            <div class="px-6 py-8 text-center text-sm text-on-surface-variant sm:px-8">
                                No students are waiting for section approval.
                            </div>
                        @else
                            <x-data-table-scroll label="Pending student enrollment requests">
                                <table class="w-full min-w-[620px] border-collapse text-left">
                                    <thead>
                                        <tr class="bg-surface-container-low/50">
                                            <th class="px-8 py-4 text-[10px] font-black uppercase tracking-widest text-on-surface-variant">Student</th>
                                            <th class="px-8 py-4 text-[10px] font-black uppercase tracking-widest text-on-surface-variant">Section</th>
                                            <th class="px-8 py-4 text-[10px] font-black uppercase tracking-widest text-on-surface-variant">Requested</th>
                                            <th class="px-8 py-4 text-right text-[10px] font-black uppercase tracking-widest text-on-surface-variant">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-outline-variant/5">
                                        @foreach ($pendingStudents as $pendingStudent)
                                            <tr>
                                                <td class="px-8 py-5">
                                                    <p class="font-bold text-on-surface">{{ $pendingStudent->name }}</p>
                                                    <p class="text-xs">Student ID: {{ $pendingStudent->student_number ?: 'Legacy account — verify against class records' }}</p>
                                                    <p class="ui-table-copy text-xs text-on-surface-variant">{{ $pendingStudent->email }}</p>
                                                </td>
                                                <td class="px-8 py-5 text-sm font-semibold text-on-surface">{{ $pendingStudent->section }}</td>
                                                <td class="px-8 py-5 text-sm text-on-surface-variant">{{ $pendingStudent->created_at?->format('M d, Y') }}</td>
                                                <td class="px-8 py-5 text-right">
                                                    <div class="flex items-center justify-end gap-2">
                                                        <form method="POST" action="{{ route('students.enrollment.decline', $pendingStudent) }}" onsubmit="return confirm('Decline {{ addslashes($pendingStudent->name) }}\'s enrollment request?');">
                                                            @csrf
                                                            <button class="inline-flex items-center gap-2 rounded-lg border border-error/35 bg-error-container/35 px-4 py-2 text-sm font-bold text-error transition-colors hover:bg-error-container/60" type="submit">
                                                                <span class="material-symbols-outlined text-lg">person_cancel</span>
                                                                Decline
                                                            </button>
                                                        </form>
                                                        <form method="POST" action="{{ route('students.enrollment.approve', $pendingStudent) }}">
                                                            @csrf
                                                            <button class="inline-flex items-center gap-2 rounded-lg bg-secondary px-4 py-2 text-sm font-bold text-surface-container-lowest transition-colors hover:bg-secondary-dim" type="submit">
                                                                <span class="material-symbols-outlined text-lg">person_check</span>
                                                                Accept
                                                            </button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </x-data-table-scroll>
                        @endif
                    </section>


                    <section class="overflow-hidden rounded-lg bg-surface-container-lowest shadow-[0_20px_40px_rgba(0,0,0,0.03)]">
                        <div class="border-b border-outline-variant/10 p-8">
                            <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-start">
                                <div>
                                    <h4 class="font-headline text-xl font-extrabold text-on-surface">Student Roster</h4>
                                    <p class="mt-2 text-sm text-on-surface-variant">Students from every section are available here. Results and ML estimates remain limited to assessments you created.</p>
                                </div>
                                <form method="GET" action="{{ route('students.index') }}" class="flex items-center gap-2">
                                    <label class="sr-only" for="student-section-filter">Filter students by section</label>
                                    <select class="rounded-lg border border-outline-variant/30 bg-surface-container-low px-3 py-2 text-sm font-bold text-on-surface focus:border-primary focus:ring-primary" id="student-section-filter" name="section" onchange="this.form.submit()">
                                        <option value="all" @selected(($selectedSection ?? 'all') === 'all')>All Sections</option>
                                        @foreach ($sections ?? [] as $sectionName)
                                            <option value="{{ $sectionName }}" @selected(($selectedSection ?? 'all') === $sectionName)>{{ $sectionName }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            </div>
                            <div class="mt-5 flex flex-wrap gap-2" aria-label="Student sections">
                                <a class="rounded-full px-4 py-2 text-xs font-black transition-colors {{ ($selectedSection ?? 'all') === 'all' ? 'bg-primary text-on-primary' : 'bg-surface-container-low text-on-surface-variant hover:bg-primary-container/30 hover:text-primary' }}" href="{{ route('students.index', ['section' => 'all']) }}">All Sections</a>
                                @foreach ($sections ?? [] as $sectionName)
                                    <a class="rounded-full px-4 py-2 text-xs font-black transition-colors {{ ($selectedSection ?? 'all') === $sectionName ? 'bg-primary text-on-primary' : 'bg-surface-container-low text-on-surface-variant hover:bg-primary-container/30 hover:text-primary' }}" href="{{ route('students.index', ['section' => $sectionName]) }}">{{ $sectionName }}</a>
                                @endforeach
                            </div>
                        </div>

                        @if ($students->isEmpty())
                            <div class="flex min-h-[20rem] flex-col items-center justify-center p-8 text-center">
                                <span class="material-symbols-outlined text-6xl text-outline-variant">school</span>
                                <h5 class="mt-4 font-headline text-2xl font-bold text-on-surface">No student accounts yet</h5>
                                <p class="mt-2 max-w-xl text-sm text-on-surface-variant">As soon as students register in the system, they will appear here automatically.</p>
                            </div>
                        @else
                            <x-data-table-scroll label="Student roster">
                                <table class="w-full min-w-[640px] border-collapse text-left">
                                    <thead>
                                        <tr class="bg-surface-container-low/50">
                                            <th class="px-8 py-4 text-[10px] font-black uppercase tracking-widest text-on-surface-variant">Student Name</th>
                                            <th class="px-8 py-4 text-[10px] font-black uppercase tracking-widest text-on-surface-variant">Section</th>
                                            <th class="px-8 py-4 text-[10px] font-black uppercase tracking-widest text-on-surface-variant">Email</th>
                                            <th class="px-8 py-4 text-[10px] font-black uppercase tracking-widest text-on-surface-variant">Status</th>
                                            <th class="px-8 py-4 text-[10px] font-black uppercase tracking-widest text-on-surface-variant">Overall ML Estimate</th>
                                            <th class="px-8 py-4 text-right text-[10px] font-black uppercase tracking-widest text-on-surface-variant">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-outline-variant/5">
                                        @foreach ($students as $student)
                                            @php
                                                $initials = collect(explode(' ', $student->name))
                                                    ->filter()
                                                    ->take(2)
                                                    ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
                                                    ->implode('');
                                            @endphp
                                            <tr class="group transition-colors hover:bg-surface-container-low/30">
                                                <td class="px-8 py-5">
                                                    <div class="flex items-center gap-3">
                                                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-container/20 font-bold text-primary">{{ $initials }}</div>
                                                        <div>
                                                            <a class="font-bold text-on-surface transition-colors hover:text-primary" href="{{ route('students.show', $student) }}">{{ $student->name }}</a>
                                                            <p class="text-xs text-on-surface-variant">Student Account</p>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-8 py-5 text-sm font-semibold text-on-surface">{{ $student->section ?: 'Unassigned' }}</td>
                                                <td class="ui-table-copy px-8 py-5 text-sm text-on-surface">{{ $student->email }}</td>
                                                <td class="px-8 py-5">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="ui-table-badge inline-flex items-center gap-2 rounded-full bg-surface-container-high px-3 py-1 text-[10px] font-black uppercase text-on-surface-variant">
                                                            <span class="h-2.5 w-2.5 rounded-full {{ $student->is_online ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                                            {{ $student->is_online ? 'Online' : 'Offline' }}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="px-8 py-5"><x-teacher-ml-level :student="$student" /></td>
                                                <td class="px-8 py-5 text-right">
                                                    <a class="inline-flex p-2 text-on-surface-variant transition-colors hover:text-primary" href="{{ route('students.show', $student) }}">
                                                        <span class="material-symbols-outlined">open_in_new</span>
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </x-data-table-scroll>
                        @endif
                    </section>
                </div>
            </main>
        </div>
    </div>
</x-app-layout>
