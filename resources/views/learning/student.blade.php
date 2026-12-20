<x-practice-layout title="Adaptive Practice & Review">
    <nav class="learning-actions" aria-label="Practice subject">
        <a href="{{ route('student.learning.index', ['subject' => 'literacy']) }}" @if($subject === 'literacy') aria-current="page" @endif>Literacy practice</a>
        <a href="{{ route('student.learning.index', ['subject' => 'numeracy']) }}" @if($subject === 'numeracy') aria-current="page" @endif>Numeracy practice</a>
    </nav>
    @if(session('learning_result'))
        @php($feedback = session('learning_result'))
        <div class="learning-card" role="status"><strong>{{ $feedback['correct'] ? 'Correct. Well done!' : 'Keep practicing.' }}</strong>
            @if(isset($feedback['expected']))<p>Answer: {{ $feedback['expected'] }}</p>@endif
            <p>This item is scheduled for review in {{ $feedback['days'] }} day(s).</p>
        </div>
    @endif
    <section class="learning-card">
        <h2>{{ ucfirst($subject) }} · Your next practice item</h2>
        <p>Practice adjusts to your answers. Reviews return when they are due.</p>
        @if($review)
            @if(!empty($question['passage']))
                <div class="learning-passage">{{ $question['passage'] }}</div>
                <x-reading-narration :text="$question['passage']" />
            @endif
            <form method="POST" action="{{ route('student.learning.answer', $review) }}" class="learning-form">
                @csrf
                <input type="hidden" name="version" value="{{ $review->version }}">
                <input type="hidden" name="attempt_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <fieldset><legend>{{ $question['question'] }}</legend>
                    @foreach($question['answers'] as $letter => $answer)
                        <label class="learning-choice"><input type="radio" name="answer" value="{{ $letter }}" required> <span>{{ $letter }}. {{ $answer }}</span></label>
                    @endforeach
                </fieldset>
                <button type="submit">Check answer & continue</button>
            </form>
        @else
            <p class="learning-empty">No unlocked items are due. Complete an assigned assessment or ask your teacher for practice items in this subject.</p>
        @endif
        @if($upcoming->isNotEmpty())<details><summary>Upcoming reviews</summary><ul>@foreach($upcoming as $entry)<li>{{ \Carbon\Carbon::parse($entry->due_at)->timezone(config('learning.timezone'))->format('M j, Y · g:i A') }}</li>@endforeach</ul></details>@endif
    </section>
    <section class="learning-card">
        <h2>Learning milestones</h2>
        <p><strong>{{ $rewards['points'] }} achievement points</strong> · {{ $rewards['streak'] }} day assessment streak</p>
        <p>Earn once per different assessment: at least 80% on five or more questions, or teacher-confirmed oral reading of at least 97%. Each qualifying assessment earns 10 points × the daily streak multiplier (maximum 2×). These points are separate from spending coins.</p>
        <div class="learning-badges">@foreach($rewards['badges'] as $badge)<div data-unlocked="{{ $badge['unlocked'] ? 'true' : 'false' }}"><strong>{{ $badge['unlocked'] ? 'Unlocked' : 'Keep going' }}: {{ $badge['label'] }}</strong><p>{{ $badge['rule'] }}</p></div>@endforeach</div>
    </section>
</x-practice-layout>
