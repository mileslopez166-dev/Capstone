<x-practice-layout :teacher="true" title="Learning Diagnostics & Curriculum Paths">
    <nav class="learning-actions"><a href="#skills">Competency paths</a><a href="#bank">Practice bank</a><a href="#diagnostics">Class diagnostics</a><a href="{{ route('teacher.learning.demo') }}">Open defense demonstration</a></nav>
    <section class="learning-card" id="skills">
        <h2>Competency paths</h2>
        <p>Use school-approved Grade 6 references. Enter your actual source; the system does not certify MATATAG alignment. Prerequisites unlock at 80% on at least five distinct items.</p>
        <form method="POST" action="{{ route('teacher.learning.competency') }}" class="learning-form">
            @csrf
            <label>Local competency code<input name="code" maxlength="80" value="{{ old('code') }}" required></label>
            <label>Competency title<input name="title" maxlength="255" value="{{ old('title') }}" required></label>
            <label>Subject<select name="subject"><option value="numeracy">Numeracy</option><option value="literacy">Literacy</option></select></label>
            <label>Curriculum reference / page<input name="source_reference" maxlength="2000" value="{{ old('source_reference') }}"></label>
            <label>Prerequisites (same subject)<select name="prerequisites[]" multiple size="4">@foreach($competencies as $skill)<option value="{{ $skill->id }}">{{ ucfirst($skill->subject) }} · {{ $skill->code }} · {{ $skill->title }}</option>@endforeach</select></label>
            <button type="submit">Add competency</button>
        </form>
        @foreach($competencies as $skill)
            <details class="learning-card"><summary>{{ $skill->code }} · {{ $skill->title }} ({{ $skill->subject }})</summary>
                <form method="POST" action="{{ route('teacher.learning.competency.update', $skill) }}" class="learning-form">@csrf @method('PATCH')
                    <input type="hidden" name="subject" value="{{ $skill->subject }}">
                    <label>Code<input name="code" value="{{ $skill->code }}" required maxlength="80"></label>
                    <label>Title<input name="title" value="{{ $skill->title }}" required maxlength="255"></label>
                    <label>Source reference<input name="source_reference" value="{{ $skill->source_reference }}" maxlength="2000"></label>
                    <label>Prerequisites<select name="prerequisites[]" multiple size="3">@foreach($competencies->where('subject', $skill->subject)->where('id', '!=', $skill->id) as $parent)<option value="{{ $parent->id }}" @selected(in_array($parent->id, $skill->prerequisites))>{{ $parent->title }}</option>@endforeach</select></label>
                    <button>Save path</button>
                </form>
            </details>
        @endforeach
        <h3>Link existing assessments</h3>
        @foreach($assessments as $assessment)<form method="POST" action="{{ route('teacher.learning.map', $assessment) }}" class="learning-form">@csrf @method('PATCH')
            <label>{{ $assessment->title }} ({{ $assessment->subject }})<select name="competency_id"><option value="">No competency gate</option>@foreach($competencies->where('subject', $assessment->subject) as $skill)<option value="{{ $skill->id }}" @selected($assessment->competency_id === $skill->id)>{{ $skill->code }} · {{ $skill->title }}</option>@endforeach</select></label>
            <button>Save assessment mapping</button>
            @if($assessment->worksheet_number)<a href="{{ route('worksheets.pdf', $assessment) }}">Download blank worksheet PDF</a>@endif
        </form>@endforeach
    </section>
    <section class="learning-card" id="bank">
        <h2>Add a practice item</h2><p>Fresh items in either subject are available to your section. Completed literacy assessments also supply review items. Start with an adequate mix of easy, middle and difficult items.</p>
        <form method="POST" action="{{ route('teacher.learning.item') }}" class="learning-form">@csrf
            <label>Subject<select name="subject"><option value="numeracy">Numeracy</option><option value="literacy">Literacy</option></select></label>
            <label>Competency<select name="competency_id"><option value="">General practice</option>@foreach($competencies as $skill)<option value="{{ $skill->id }}">{{ $skill->subject }} · {{ $skill->title }}</option>@endforeach</select></label>
            <label>Question<textarea name="question" required maxlength="1000">{{ old('question') }}</textarea></label>
            <label>Practice passage (optional)<textarea name="passage" maxlength="10000">{{ old('passage') }}</textarea></label>
            @foreach(['A', 'B', 'C', 'D'] as $letter)<label>Option {{ $letter }}<input name="answers[{{ $letter }}]" maxlength="255" required value="{{ old('answers.'.$letter) }}"></label>@endforeach
            <label>Correct answer<select name="correct_answer">@foreach(['A', 'B', 'C', 'D'] as $letter)<option>{{ $letter }}</option>@endforeach</select></label>
            <label>Provisional item difficulty<select name="difficulty"><option value="-1">Easy (b = −1)</option><option value="0" selected>Middle (b = 0)</option><option value="1">Difficult (b = 1)</option></select></label>
            <button>Add practice item</button>
        </form>
        <h3>Recent bank items</h3><ul>@forelse($items as $item)<li>{{ ucfirst($item->subject) }} · {{ $item->question['question'] }} · b = {{ $item->difficulty }} ({{ str_replace('_', ' ', $item->difficulty_source) }})</li>@empty<li>No practice items yet.</li>@endforelse</ul>{{ $items->links() }}
    </section>
    <section class="learning-card" id="diagnostics">
        <h2>Class competency evidence</h2><p>{{ $students->count() }} approved learners in your section. A missing score means evidence is unavailable.</p>
        <x-data-table-scroll label="Competency weaknesses"><table class="learning-table"><thead><tr><th>Competency</th><th>With evidence</th><th>Mastered</th><th>Average</th></tr></thead><tbody>@forelse($summary as $row)<tr><td>{{ $row['skill']->title }}</td><td>{{ $row['assessed'] }}</td><td>{{ $row['mastered'] }}</td><td>{{ $row['average'] === null ? 'No evidence' : round($row['average'], 1).'%' }}</td></tr>@empty<tr><td colspan="4">Add competency mappings to identify weaknesses.</td></tr>@endforelse</tbody></table></x-data-table-scroll>
        <h3>Confirmed oral reading: latest per learner and assessment</h3>
        @php($totalWords = $oral->sum('words'))
        <p>Weighted miscue percentage: {{ $totalWords ? round($oral->sum('miscues') * 100 / $totalWords, 2).'%' : 'No confirmed evidence' }}.
            @foreach(['Frustration', 'Instructional', 'Independent'] as $level) {{ $level }}: {{ $oral->where('level', $level)->count() }}. @endforeach
        </p>
        <x-data-table-scroll label="Class miscue distribution"><table class="learning-table"><thead><tr><th>Learner ID</th><th>Passage</th><th>Miscues</th><th>Miscue %</th><th>WCPM</th><th>Word reading level</th></tr></thead><tbody>@forelse($oral as $row)<tr><td>{{ $row['student'] }}</td><td>{{ $row['assessment'] }}</td><td>{{ $row['miscues'] }}</td><td>{{ $row['miscue_percent'] ?? 'No evidence' }}</td><td>{{ $row['wcpm'] ?? 'Time not recorded' }}</td><td>{{ $row['level'] }}</td></tr>@empty<tr><td colspan="6">No teacher-confirmed oral reading results yet.</td></tr>@endforelse</tbody></table></x-data-table-scroll>
    </section>
    <section class="learning-card">
        <h2>Local Rasch evidence & review trace</h2><p>P(correct) = 1 / (1 + exp(−(θ − b))). Practice chooses an unlocked, due item nearest the learner estimate, on a separate scale per teacher and subject. Initial author bands are provisional. Estimates require further psychometric validation.</p>
        <form method="POST" action="{{ route('teacher.learning.calibrate') }}" class="learning-form">@csrf<label>Subject<select name="subject"><option value="numeracy">Numeracy</option><option value="literacy">Literacy</option></select></label><button>Estimate difficulty from real practice data</button></form>
        <p>Minimum: 20 learners, five connected items, ten different learners per item, and both correct and incorrect responses to each item. Only each learner’s latest response to an item is used. These minimums do not establish diagnostic validity.</p>
        @foreach($calibrations as $run)<p>{{ $run->subject }} · {{ $run->created_at }} · {{ json_decode($run->evidence, true)['status'] }} · {{ json_decode($run->evidence, true)['responses'] }} responses</p>@endforeach
        <x-data-table-scroll label="Adaptive practice trace"><table class="learning-table"><thead><tr><th>Learner ID</th><th>Subject</th><th>Correct</th><th>θ before → after</th><th>Item b</th><th>Difficulty evidence</th><th>Next review</th></tr></thead><tbody>@forelse($traces as $trace)<tr><td>{{ $trace->name }}</td><td>{{ $trace->subject }}</td><td>{{ $trace->correct ? 'Yes' : 'No' }}</td><td>{{ $trace->theta_before }} → {{ $trace->theta_after }}</td><td>{{ $trace->difficulty }}</td><td>{{ $trace->difficulty_source }}</td><td>{{ $trace->next_due_at }}</td></tr>@empty<tr><td colspan="7">No practice responses recorded.</td></tr>@endforelse</tbody></table></x-data-table-scroll>
    </section>
</x-practice-layout>
