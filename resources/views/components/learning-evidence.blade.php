@props(['submissions', 'audience' => 'student'])
@php
    $attemptHistory = \App\Support\LearningEvidence::attempts($submissions);
    $followUps = \App\Support\LearningEvidence::followUps($submissions);
@endphp
<section {{ $attributes->class(['rounded-lg bg-surface-container-lowest p-6 shadow-sm']) }} aria-label="Assessment progress evidence">
    <h2 class="text-xl font-bold">Assessment Progress Evidence</h2>
    <p class="mt-2 text-sm text-on-surface-variant">Compare recorded results separately from coins, XP and leaderboard rank. Oral reading uses WRP. Repeating the same test can reflect familiarity; a new comparable assessment and teacher review provide stronger evidence of progress.</p>
    <h3 class="mb-3 mt-5 font-bold">Results on the same assessment</h3>
    <x-data-table-scroll label="Assessment attempt history">
        <table class="w-full min-w-[650px] text-left text-sm">
            <thead><tr><th class="p-3">Assessment / measure</th><th class="p-3">First score</th><th class="p-3">Latest score</th><th class="p-3">Change</th><th class="p-3">Scored attempts</th></tr></thead>
            <tbody>@forelse($attemptHistory as $row)<tr class="border-t border-outline-variant/20">
                <td class="p-3"><strong>{{ $row['title'] }}</strong><p>{{ $row['subject'] }} · {{ $row['measure'] }}</p>@if($audience === 'teacher' && $row['subject'] === 'Literacy')<a class="font-bold text-primary" href="{{ route('teacher.phil-iri.show', $row['latest_submission']) }}">Review result and support plan</a>@elseif($audience === 'teacher')<a class="font-bold text-primary" href="#student-completed-activities">Review result and support plan below</a>@endif</td>
                <td class="p-3">{{ $row['baseline'] }}%</td><td class="p-3">{{ $row['latest'] }}% @if(!$row['confirmed'])<p class="text-xs">Awaiting teacher confirmation</p>@endif</td><td class="p-3">{{ $row['difference'] === null ? 'Baseline only' : ($row['difference'] > 0 ? '+' : '').$row['difference'].' percentage points' }}</td><td class="p-3">{{ $row['attempts'] }}</td>
            </tr>@empty<tr><td class="p-3" colspan="5">Complete a scored assessment to establish a baseline.</td></tr>@endforelse</tbody>
        </table>
    </x-data-table-scroll>
    <h3 class="mb-3 mt-6 font-bold">Teacher-linked follow-up assessments</h3>
    <x-data-table-scroll label="Teacher-linked assessment comparisons">
        <table class="w-full min-w-[650px] text-left text-sm">
            <thead><tr><th class="p-3">Baseline → follow-up</th><th class="p-3">Baseline score</th><th class="p-3">Follow-up score</th><th class="p-3">Progress / status</th></tr></thead>
            <tbody>@forelse($followUps as $row)@php($comparison = $row['comparison'])<tr class="border-t border-outline-variant/20">
                <td class="p-3">{{ $row['baseline_title'] }} → {{ $row['title'] }}@if($row['comparison_basis'])<p class="mt-1 text-xs">Teacher's comparison basis: {{ $row['comparison_basis'] }}</p>@endif @if($audience === 'teacher')<br><a class="font-bold text-primary" href="#student-completed-activities">Review follow-up plan below</a>@endif</td>
                <td class="p-3">{{ $comparison['before']['score'] === null ? 'Awaiting score' : $comparison['before']['score'].'%' }}</td>
                <td class="p-3">{{ ($comparison['after']['score'] ?? null) === null ? 'Awaiting score' : $comparison['after']['score'].'%' }}</td>
                <td class="p-3">{{ $comparison['difference'] === null ? $row['status'] : (!$comparison['confirmed'] ? 'Recorded scores — awaiting teacher confirmation' : $comparison['change_label'].' ('.($comparison['difference'] > 0 ? '+' : '').$comparison['difference'].' percentage points)') }}</td>
            </tr>@empty<tr><td class="p-3" colspan="4">No teacher-linked follow-up assessment yet. Teachers can link one from the assessment result's intervention plan.</td></tr>@endforelse</tbody>
        </table>
    </x-data-table-scroll>
</section>
