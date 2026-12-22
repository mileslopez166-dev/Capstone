@props(['submission' => null, 'live' => false, 'showLink' => true])
@php
    $comparison = $submission ? \App\Support\ClassificationEvidence::summary($submission) : null;
    $canReview = $submission && auth()->user()?->isTeacher()
        && (int) $submission->assessment?->created_by === (int) auth()->id();
@endphp
<section class="my-4 rounded-lg border border-outline-variant/40 bg-surface p-4 text-sm" aria-label="Classification comparison"
    data-classification-comparison data-status="{{ $comparison['status'] ?? '' }}" @if($live) hidden @endif>
    <p class="font-bold">Official classification: <span data-classification-official>{{ $comparison['official_level'] ?? 'Not available' }}</span></p>
    <p class="mt-2" data-classification-message>{{ $comparison['message'] ?? '' }}</p>
    @if($submission && !$comparison['confirmed'] && $submission->assessment?->assessment_type === 'oral_reading')
        <p class="mt-2">Oral reading observations are awaiting teacher confirmation.</p>
    @endif
    @if($canReview && $showLink)
        <a class="ui-button ui-button-secondary mt-3 min-h-12" href="{{ route('teacher.classification-review.show', $submission) }}">Review classification</a>
    @endif
</section>
