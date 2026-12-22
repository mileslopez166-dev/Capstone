<x-app-layout>
    @php
        $teacher = auth()->user();
        $initials = collect(explode(' ', $teacher->name))->map(fn($part) => substr($part, 0, 1))->take(2)->implode('');
        $oral = $submission->assessment->assessment_type === 'oral_reading';
    @endphp
    <div class="min-h-screen bg-surface">
    <x-teacher-sidebar :teacher-name="$teacher->name" :teacher-initials="$initials" active="reports" />
    <div class="lg:ml-72"><x-teacher-topbar :teacher-name="$teacher->name" :teacher-initials="$initials" /></div>
    <main class="mx-auto max-w-6xl space-y-6 px-4 py-6 lg:ml-72 lg:px-8">
        <header class="teacher-workspace-heading space-y-3">
            <a class="font-bold text-primary" href="{{ route('reports.student', $submission->user_id) }}">Back to student report</a>
            <h1 class="text-2xl font-bold">Classification review</h1>
            <p>{{ $submission->student->name }} · {{ $submission->assessment->title }} · Attempt {{ $submission->attempt_number }}</p>
            <a class="ui-button ui-button-secondary min-h-12" href="{{ route('teacher.assessment-evidence.export', ['assessment' => $submission->assessment_id, 'student_id' => $submission->user_id]) }}">Download attempt evidence</a>
        </header>
        @if(session('status'))<p class="rounded-lg bg-primary/10 p-4" role="status">{{ session('status') }}</p>@endif
        @if($errors->any())<div class="rounded-lg border border-error p-4" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <x-classification-comparison :submission="$submission" :show-link="false" />
        <div class="grid gap-4 md:grid-cols-2">
            <section class="rounded-lg border border-outline-variant/40 bg-surface p-5">
                <h2 class="font-bold">Formula-based result</h2>
                <p class="mt-3 text-xl font-bold">{{ $comparison['official_level'] ?? 'Not available' }}</p>
                <p>{{ \App\Support\AssessmentScores::percentage($submission) ?? 'Not recorded' }}%</p>
                <p class="mt-3 text-sm">This result governs the assessment. Review the recorded answers or reading observations when a correction is needed.</p>
                @if($oral)<a class="ui-button ui-button-secondary mt-4 min-h-12" href="{{ route('teacher.phil-iri.show', $submission) }}">Review or correct oral observations</a>@endif
            </section>
            <section class="rounded-lg border border-outline-variant/40 bg-surface p-5">
                <h2 class="font-bold">Supplementary ML prediction</h2>
                <p class="mt-3 text-xl font-bold">{{ $submission->mlPrediction?->prediction ?? 'Unavailable' }}</p>
                @if($submission->mlPrediction)<p class="mt-2 break-words text-sm">Model: {{ $submission->mlPrediction->model_name }}</p>@endif
                <p class="mt-2">{{ $comparison['current_prediction'] ? 'Current assessment inputs' : 'Awaiting a verified refresh' }}</p>
                <p class="mt-3 text-sm">A disagreement does not change the official result. Review the evidence and record your decision below.</p>
                <form method="POST" action="{{ route('teacher.classification-review.refresh', $submission) }}" class="mt-4">
                    @csrf
                    <input type="hidden" name="source_revision" value="{{ $comparison['revision'] }}">
                    <button class="ui-button ui-button-secondary min-h-12" type="submit">Refresh ML prediction</button>
                </form>
            </section>
        </div>
        @if($comparison['official_level'])
            <form method="POST" action="{{ route('teacher.classification-review.store', $submission) }}" class="space-y-4 rounded-lg border border-outline-variant/40 bg-surface p-5">
                @csrf
                <input type="hidden" name="source_revision" value="{{ $comparison['revision'] }}">
                <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <h2 class="font-bold">Teacher review decision</h2>
                <p>The formula-based classification remains official. If the source observations are incorrect, correct them before recording this decision.</p>
                <label for="classification-reason" class="block font-bold">Evidence checked and reason</label>
                <textarea class="min-h-32 w-full rounded-lg border border-outline-variant bg-surface p-3" id="classification-reason" name="reason" minlength="10" maxlength="2000" required>{{ old('reason') }}</textarea>
                <p class="text-sm">Describe what you checked and why the official result is retained. Avoid repeating personal student details in the note.</p>
                <button type="submit" class="ui-button min-h-12">Record teacher review</button>
            </form>
        @endif
        <section class="space-y-4 rounded-lg border border-outline-variant/40 bg-surface p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-bold">Review and correction history</h2>
                <a class="ui-button ui-button-secondary min-h-12" href="{{ route('teacher.classification-review.export', $submission) }}">Download review evidence CSV</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead><tr><th class="p-3">Event / UTC</th><th class="p-3">Official before → after</th><th class="p-3">ML before → after</th><th class="p-3">Teacher record</th><th class="p-3">Reason</th></tr></thead>
                    <tbody>
                    @forelse($history as $review)
                        <tr class="border-t border-outline-variant/30">
                            <td class="p-3">{{ str_replace('_', ' ', $review->action) }}<br>{{ $review->created_at->utc()->format('Y-m-d H:i:s') }}</td>
                            <td class="p-3">{{ $review->before_state['official']['level'] ?? 'Unavailable' }} → {{ $review->after_state['official']['level'] ?? 'Unavailable' }}</td>
                            <td class="p-3">{{ $review->before_state['prediction']['level'] ?? 'Unavailable' }} → {{ $review->after_state['prediction']['level'] ?? 'Unavailable' }}</td>
                            <td class="p-3">{{ $review->reviewed_by ?? 'Removed account' }}</td>
                            <td class="max-w-sm break-words p-3">{{ $review->reason }}</td>
                        </tr>
                    @empty<tr><td class="p-3" colspan="5">No reviews recorded for this attempt.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
            {{ $history->links() }}
        </section>
    </main>
    </div>
</x-app-layout>
