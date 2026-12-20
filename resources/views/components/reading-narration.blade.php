@props(['text'])
<div class="learning-actions" data-reading-narration data-text="{{ $text }}">
    <button type="button" data-narration-start>Listen to passage</button><button type="button" data-narration-stop hidden>Stop reading</button>
    <span data-narration-status role="status">Uses an installed device voice when available.</span>
</div>
