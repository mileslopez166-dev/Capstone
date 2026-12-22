<x-app-layout>
    @php
        $teacher = auth()->user();
        $initials = collect(explode(' ', $teacher->name))->filter()->take(2)->map(fn ($part) => strtoupper(substr($part, 0, 1)))->implode('');
        $oral = $result['assessment_type'] === 'oral_reading';
        $manualComprehension = (int) $submission->question_count === 0;
    @endphp
    <div class="min-h-screen bg-surface">
    <x-teacher-sidebar :teacher-name="$teacher->name" :teacher-initials="$initials" active="reports" />
    <div class="lg:ml-72"><x-teacher-topbar :teacher-name="$teacher->name" :teacher-initials="$initials" /></div>
    <main class="phil-page lg:ml-72">
        <div class="phil-content">
            <header class="teacher-workspace-heading">
                <a class="phil-back" href="{{ route('reports.student', $submission->user_id) }}"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Student report</a>
                <h1>Literacy Scoring</h1>
                <p>{{ $submission->student?->name ?? 'Student' }} / {{ $submission->assessment->title }} / Attempt {{ $submission->attempt_number }}</p>
            </header>
            @if (session('status'))<p class="phil-notice" role="status">{{ session('status') }}</p>@endif
            @if ($errors->any())<div class="phil-errors" role="alert"><strong>Please check the scoring details.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <x-phil-iri-result :result="$result" :submission="$submission" />
            <x-classification-comparison :submission="$submission" />
            <x-assessment-coin-reward :submission="$submission" />
            <x-teacher-answer-key :questions="$submission->questionsForReview()" :context="$submission->selection_context ?? []" :answers="$submission->answers ?? []" />
            @if ($oral)
                <form class="phil-scoring-form" method="POST" action="{{ route('teacher.phil-iri.update', $submission) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="source_revision" value="{{ (int) $submission->classification_revision }}">
                    <h2>Teacher Observation</h2>
                    <div class="phil-form-fields">
                        <label for="phil-words">Passage word count<input id="phil-words" name="word_count" type="number" min="1" max="10000" value="{{ old('word_count', $result['word_count'] ?: '') }}" required></label>
                        <label for="phil-miscues">Counted miscues<input id="phil-miscues" name="miscues" type="number" min="0" max="10000" value="{{ old('miscues', $result['miscues'] ?? $result['marked_miscues'] ?? '') }}" required></label>
                        <label for="phil-seconds">Reading time in seconds (optional)<input id="phil-seconds" name="reading_seconds" type="number" min="1" max="604800" value="{{ old('reading_seconds', $result['reading_seconds']) }}"></label>
                    </div>
                    <p class="phil-note">Red-marked words provide the initial miscue count. Confirm counted miscues using the Phil-IRI guidelines; self-corrections and dialectal variations are not errors.</p>
                    @if ($manualComprehension)
                        <h3>Orally Administered Comprehension</h3>
                        <div class="phil-form-fields">
                            <label for="phil-correct">Correct answers<input id="phil-correct" name="comprehension_correct" type="number" min="0" max="1000" value="{{ old('comprehension_correct', $result['question_count'] ? $result['correct_count'] : '') }}"></label>
                            <label for="phil-questions">Total questions<input id="phil-questions" name="comprehension_questions" type="number" min="1" max="1000" value="{{ old('comprehension_questions', $result['question_count'] ?: '') }}"></label>
                        </div>
                    @endif
                    <label class="mt-4 block" for="oral-review-reason">Reason for confirming or correcting the observations</label>
                    <textarea class="mt-2 min-h-24 w-full rounded-lg border border-outline-variant p-3" id="oral-review-reason" name="review_reason" minlength="10" maxlength="2000" required>{{ old('review_reason') }}</textarea>
                    <button class="ui-button mt-4 min-h-12" type="submit"><span class="material-symbols-outlined" aria-hidden="true">save</span>Save scoring</button>
                </form>
                @if ($submission->assessment->readingPassage() !== '')
                    <details class="phil-passage"><summary>Reading passage</summary><p>{{ $submission->assessment->readingPassage() }}</p></details>
                @endif
            @endif
            <x-phil-iri-rubric />
        </div>
    </main>
    </div>
</x-app-layout>
