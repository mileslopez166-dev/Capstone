<aside class="learning-break" data-session-reminder data-user="{{ auth()->id() }}" data-minutes="{{ config('learning.session_minutes') }}" hidden aria-label="Eye rest reminder">
    <p role="status"><strong>Time for a short eye break.</strong> Look away from the screen, blink and stretch. Your work stays open.</p>
    <div class="learning-actions"><button type="button" data-break-done>I took a break</button><button type="button" data-break-later>Remind me in 5 minutes</button></div>
</aside>
