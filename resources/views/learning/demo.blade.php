<x-practice-layout :teacher="true" title="Rasch & Spaced Review Demonstration">
    <section class="learning-card" data-learning-demo>
        <h2>Synthetic demonstration</h2><p>This example uses made-up items. It does not save student data, grades, rewards or calibration results.</p>
        <p>P(correct) = 1 / (1 + exp(−(θ − b))). Each answer updates a bounded MAP estimate with a N(0, 2²) prior. The next item is nearest θ.</p>
        <p data-demo-current role="status"></p>
        <div class="learning-actions"><button type="button" data-demo-answer="1">Simulate correct answer</button><button type="button" data-demo-answer="0">Simulate incorrect answer</button><button type="button" data-demo-reset>Reset example</button></div>
        <x-data-table-scroll label="Synthetic adaptation trace"><table class="learning-table"><thead><tr><th>Answer</th><th>Item b</th><th>θ before → after</th><th>Correct probability</th></tr></thead><tbody data-demo-trace></tbody></table></x-data-table-scroll>
        <h3>SM-2 review schedule example</h3><p>Correct maps to quality 4; incorrect maps to quality 1. First success: 1 day; second: 6 days; later: ceiling(previous interval × easiness). An incorrect answer resets repetitions and returns in 1 day.</p>
        <div class="learning-actions"><button type="button" data-demo-review="4">Simulate remembered item</button><button type="button" data-demo-review="1">Simulate forgotten item</button></div><p data-demo-schedule role="status"></p>
        <a href="{{ route('teacher.learning.index') }}">Back to actual class diagnostics</a>
    </section>
</x-practice-layout>
