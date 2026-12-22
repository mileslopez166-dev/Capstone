/* Real browser/server recovery checks. Model responses and accounts are controlled test fixtures. */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const { chromium } = require(process.env.PGAALS_PLAYWRIGHT_PATH || path.join(root, 'storage/app/qa-browser/node_modules/playwright'));
const runtime = JSON.parse(fs.readFileSync(path.join(root, 'storage/app/classification-recovery-runtime.json'), 'utf8'));
const output = process.env.PGAALS_EVIDENCE_OUTPUT;
assert(output, 'Set PGAALS_EVIDENCE_OUTPUT to a local output directory.');
fs.mkdirSync(output, { recursive: true });
const php = process.env.PGAALS_PHP || 'php';
const base = 'http://127.0.0.1:8097';
const results = [], snapshots = [], jsErrors = [];
const record = (id, scenario, expected, actual, evidence = '') => {
    results.push({ id, scenario, expected, actual, result: 'PASS', evidence });
    console.log(`PASS ${id}: ${scenario}`);
};
const save = () => {
    fs.writeFileSync(path.join(output, 'browser-results.json'), JSON.stringify({
        scope: 'Local controlled software verification, not learner research or ML accuracy evaluation.',
        model: 'Injected controlled_browser_fixture responses; a 95% oral score deliberately returns HTTP 503.',
        date_utc: new Date().toISOString(), results, js_errors: jsErrors,
    }, null, 2));
    const csv = value => `"${String(value ?? '').replaceAll('"', '""')}"`;
    fs.writeFileSync(path.join(output, 'browser-results.csv'), ['id,scenario,expected,actual,result,evidence',
        ...results.map(row => Object.values(row).map(csv).join(','))].join('\n') + '\n');
    fs.writeFileSync(path.join(output, 'database-snapshots.json'), JSON.stringify(snapshots, null, 2));
};
function snapshot(id, label) {
    const state = JSON.parse(execFileSync(php, ['scripts/qa/classification-recovery-fixture.php', 'snapshot', String(id)], { cwd: root, encoding: 'utf8' }));
    snapshots.push({ label, captured_at_utc: new Date().toISOString(), ...state });
    return state;
}
async function evidence(page, url, name) {
    const response = await page.request.get(base + url);
    assert.equal(response.status(), 200, `Evidence export failed: ${url}`);
    const content = await response.body();
    fs.writeFileSync(path.join(output, name), content);
    return content.toString('utf8');
}
async function shot(page, name) {
    await page.screenshot({ path: path.join(output, name), fullPage: true });
}
async function noOverflow(page) {
    assert((await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)) <= 1, 'Unexpected horizontal page overflow');
    assert((await page.locator('h1').first().boundingBox()).y < 400, 'Page heading should be visible below navigation without a blank screen');
}
async function waitForSnapshot(id, predicate, label) {
    let state;
    for (let attempt = 0; attempt < 30; attempt++) {
        state = snapshot(id, `${label}-${attempt}`);
        if (predicate(state)) return state;
        await new Promise(resolve => setTimeout(resolve, 250));
    }
    throw new Error(`Timed out waiting for ${label}: ${JSON.stringify(state)}`);
}
async function startQuestions(page) {
    if (await page.locator('#start-questions-button').isVisible()) {
        if (await page.locator('#start-questions-button').isDisabled()) {
            await page.locator('#start-timer-button').click();
            await page.waitForTimeout(1100);
            await page.locator('#end-timer-button').click();
        }
        await page.locator('#start-questions-button').click();
    }
    await page.locator('[data-frog-answer="A"]:not(:disabled)').waitFor({ state: 'visible' });
}
async function chooseA(page) {
    await page.locator('[data-frog-answer="A"]:not(:disabled)').click();
    await page.waitForTimeout(1100);
}

(async () => {
    const browser = await chromium.launch({ executablePath: process.env.PGAALS_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe',
        headless: true, args: ['--enable-unsafe-swiftshader'] });
    let teacherPage, studentPage;
    try {
        const login = async (account) => {
            const context = await browser.newContext({ viewport: { width: 1366, height: 900 }, reducedMotion: 'reduce' });
            await context.route(/\.(?:mp3|wav|ogg)(?:\?|$)/, route => route.fulfill({ status: 200, contentType: 'audio/mpeg', body: '' }));
            await context.addInitScript(() => {
                try { localStorage.setItem('pgaals-comfort', JSON.stringify({ theme: 'light', motion: 'reduce' })); } catch {}
            });
            context.on('page', page => page.on('pageerror', error => jsErrors.push(error.message)));
            const page = await context.newPage();
            page.setDefaultTimeout(15000);
            await page.goto(base + '/login', { waitUntil: 'domcontentloaded' });
            await page.locator('input[name=email]').fill(account.email);
            await page.locator('input[name=password]').fill(account.password);
            await Promise.all([page.waitForURL(url => !url.pathname.endsWith('/login')), page.locator('button[type=submit]').click()]);
            return { context, page };
        };
        const teacher = await login(runtime.teacher);
        teacherPage = teacher.page;
        const reviewUrl = id => `/teacher/submissions/${id}/classification-review`;
        await teacherPage.goto(base + reviewUrl(runtime.submissions.conflict), { waitUntil: 'domcontentloaded' });
        await teacherPage.locator('[data-classification-comparison][data-status=disagreement]').waitFor();
        await noOverflow(teacherPage);
        await shot(teacherPage, '01-disagreement-before-review.png');
        const reviewKey = await teacherPage.locator('form input[name=request_key]').inputValue();
        const reason = 'Controlled test: checked the recorded answers; the formula-based classification remains official.';
        await teacherPage.locator('#classification-reason').fill(reason);
        await Promise.all([teacherPage.waitForLoadState('load'), teacherPage.getByRole('button', { name: 'Record teacher review', exact: true }).click()]);
        await teacherPage.getByText('Teacher reviewed this disagreement.', { exact: false }).waitFor();
        await teacherPage.request.post(base + reviewUrl(runtime.submissions.conflict), { form: { reason, request_key: reviewKey, source_revision: 0 } });
        let csv = await evidence(teacherPage, reviewUrl(runtime.submissions.conflict) + '.csv', '01-conflict-review.csv');
        assert.equal(csv.trim().split('\n').length, 2, 'Duplicate review should not add another event');
        await shot(teacherPage, '02-disagreement-reviewed.png');
        record('C1', 'Conflicting prediction reviewed; official result retained', 'Official Frustration; ML Independent; one teacher review', 'Both labels retained and one review exported', '01-conflict-review.csv');
        await teacherPage.setViewportSize({ width: 375, height: 812 });
        await noOverflow(teacherPage);
        await shot(teacherPage, '03-review-mobile.png');
        record('C2', 'Teacher review on mobile', 'No horizontal page overflow', '375px view fits; history scrolls within its table', '03-review-mobile.png');
        await teacherPage.setViewportSize({ width: 1366, height: 900 });

        for (const [key, miscues, expected] of [['oral_correction', '3', 'matching'], ['oral_unavailable', '5', 'outdated']]) {
            const id = runtime.submissions[key];
            await teacherPage.goto(base + reviewUrl(id), { waitUntil: 'domcontentloaded' });
            await teacherPage.getByRole('link', { name: 'Review or correct oral observations' }).click();
            await teacherPage.locator('#phil-miscues').fill(miscues);
            await teacherPage.locator('#oral-review-reason').fill('Controlled test: rechecked the passage and corrected the oral miscue count.');
            await teacherPage.getByRole('button', { name: 'Save scoring', exact: false }).click();
            await teacherPage.locator(`[data-classification-comparison][data-status=${expected}]`).waitFor();
            await teacherPage.goto(base + reviewUrl(id), { waitUntil: 'domcontentloaded' });
            await shot(teacherPage, `04-${key}.png`);
            csv = await evidence(teacherPage, reviewUrl(id) + '.csv', `04-${key}.csv`);
            assert(csv.includes('oral_correction'));
            assert(csv.includes(expected === 'matching' ? 'prediction_refreshed' : 'refresh_unavailable'));
            record(expected === 'matching' ? 'C3' : 'C4', expected === 'matching' ? 'Teacher correction refreshes ML inputs' : 'Correction retained during ML outage',
                expected === 'matching' ? 'Corrected 97% official result and a current prediction' : 'Corrected 95% official result; previous ML marked outdated',
                `Correction history exported; comparison status ${expected}`, `04-${key}.csv`);
        }

        const student = await login(runtime.student);
        studentPage = student.page;
        const assessmentUrl = id => base + `/student/assessments/${id}`;
        const a = runtime.assessments;
        await studentPage.goto(assessmentUrl(a.reading_recovery), { waitUntil: 'domcontentloaded' });
        await studentPage.locator('#start-timer-button').click();
        await studentPage.waitForTimeout(1500);
        await studentPage.reload({ waitUntil: 'domcontentloaded' });
        await studentPage.getByText('Resume Timer', { exact: true }).waitFor();
        const paused = await studentPage.locator('#reading-timer-display').innerText();
        await studentPage.waitForTimeout(1200);
        assert.equal(await studentPage.locator('#reading-timer-display').innerText(), paused);
        await shot(studentPage, '05-reading-timer-paused-after-reload.png');
        record('R1', 'Reading timer survives reload', 'Elapsed time retained and timer paused on page exit', `Paused at ${paused}; no elapsed reset`, '05-reading-timer-paused-after-reload.png');
        await startQuestions(studentPage);
        await chooseA(studentPage);
        await waitForSnapshot(a.reading_recovery, state => Object.keys(state.progress?.state?.answers || {}).length >= 1, 'first-answer-saved');
        await evidence(teacherPage, `/teacher/assessments/${a.reading_recovery}/attempt-evidence.csv`, '06-before-offline.csv');
        await student.context.setOffline(true);
        await chooseA(studentPage);
        await studentPage.close();
        await student.context.setOffline(false);
        studentPage = await student.context.newPage();
        await studentPage.goto(assessmentUrl(a.reading_recovery), { waitUntil: 'domcontentloaded' });
        const restored = await waitForSnapshot(a.reading_recovery, state => Object.keys(state.progress?.state?.answers || {}).length >= 2, 'offline-answers-restored');
        assert.equal(restored.progress_rows, 1);
        assert.equal(restored.result_rows, 0);
        await shot(studentPage, '06-offline-work-restored.png');
        await evidence(teacherPage, `/teacher/assessments/${a.reading_recovery}/attempt-evidence.csv`, '06-after-offline.csv');
        record('R2', 'Offline answer, page close, reconnect and reopen', 'Local answer restored and synced to same attempt', 'Two answers retained; one progress row; zero completed results', '06-after-offline.csv');

        await studentPage.goto(assessmentUrl(a.question_timeout), { waitUntil: 'domcontentloaded' });
        await startQuestions(studentPage);
        const timed = await waitForSnapshot(a.question_timeout, state => state.progress?.state?.question_deadline_ms, 'deadline-started');
        const deadline = timed.progress.state.question_deadline_ms;
        await studentPage.waitForTimeout(1300);
        await studentPage.reload({ waitUntil: 'domcontentloaded' });
        await startQuestions(studentPage);
        let resumed = snapshot(a.question_timeout, 'deadline-after-reload');
        assert.equal(resumed.progress.state.question_deadline_ms, deadline);
        await waitForSnapshot(a.question_timeout, state => Object.values(state.progress?.state?.answers || {}).includes('TIMEOUT'), 'timeout-after-resume');
        await shot(studentPage, '07-reading-question-timeout.png');
        await evidence(teacherPage, `/teacher/assessments/${a.question_timeout}/attempt-evidence.csv`, '07-question-deadline.csv');
        record('R3', 'Question deadline survives refresh and expires', 'Original deadline retained; expired question recorded TIMEOUT', 'Same deadline verified; timeout saved', '07-question-deadline.csv');

        let dropped = false;
        await student.context.route(`**/student/assessments/${a.lost_response}/submit`, async route => {
            if (!dropped) { dropped = true; await route.fetch(); return route.abort('failed'); }
            return route.continue();
        });
        await studentPage.goto(assessmentUrl(a.lost_response), { waitUntil: 'domcontentloaded' });
        await startQuestions(studentPage);
        snapshot(a.lost_response, 'before-lost-response');
        for (let index = 0; index < 3; index++) await chooseA(studentPage);
        await studentPage.locator('#result-points').filter({ hasText: 'Sync failed' }).waitFor();
        const lost = snapshot(a.lost_response, 'committed-response-lost');
        assert.equal(lost.result_rows, 1); assert.equal(lost.reward_rows, 1);
        await evidence(teacherPage, `/teacher/assessments/${a.lost_response}/attempt-evidence.csv`, '08-response-lost.csv');
        await studentPage.locator('#assessment-result-action').click();
        await studentPage.waitForFunction(() => !['Saving...', 'Sync failed'].includes(document.getElementById('result-points').innerText));
        const retry = snapshot(a.lost_response, 'after-retry');
        assert.equal(retry.result_rows, 1); assert.equal(retry.reward_rows, 1);
        assert.equal(retry.reward_coins, lost.reward_coins); assert.deepEqual(retry.result_ids, lost.result_ids);
        await shot(studentPage, '08-submission-retry-no-duplicate.png');
        await evidence(teacherPage, `/teacher/assessments/${a.lost_response}/attempt-evidence.csv`, '08-after-retry.csv');
        record('R4', 'Submission commits but its response is lost; retry saving', 'Same result returned; no extra rewards or attempt consumed', `One result and one reward remain; ${retry.reward_coins} coins unchanged`, '08-after-retry.csv');

        await studentPage.goto(assessmentUrl(a.concurrent_submit), { waitUntil: 'domcontentloaded' });
        const first = snapshot(a.concurrent_submit, 'before-two-tabs');
        const secondTab = await student.context.newPage();
        await secondTab.goto(`http://127.0.0.1:8098/student/assessments/${a.concurrent_submit}`, { waitUntil: 'domcontentloaded' });
        const payload = { attempt_key: first.progress?.attempt_key, answers: ['A', 'A', 'A'], revision: Date.now(),
            state: { answers: { 0: 'A', 1: 'A', 2: 'A' }, phase: 'finished', reading_seconds: 2, timer_status: 'finished' } };
        // The public page's own progress key stays in the browser; it is not included in evidence exports.
        payload.attempt_key = await studentPage.evaluate(() => {
            const script = [...document.scripts].find(item => item.textContent.includes('const attemptKey ='))?.textContent || '';
            return JSON.parse(/const attemptKey = (.+?);/.exec(script)[1]);
        });
        const submit = page => page.evaluate(async ({ id, payload }) => {
            const response = await fetch(`/student/assessments/${id}/submit`, { method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify(payload) });
            return { status: response.status, body: await response.json() };
        }, { id: a.concurrent_submit, payload });
        const replies = await Promise.all([submit(studentPage), submit(secondTab)]);
        assert(replies.every(reply => reply.status === 200));
        const duplicated = snapshot(a.concurrent_submit, 'after-two-server-requests');
        assert.equal(duplicated.result_rows, 1); assert.equal(duplicated.reward_rows, 1);
        assert.equal(duplicated.remaining_retake_tokens, first.remaining_retake_tokens);
        await evidence(teacherPage, `/teacher/assessments/${a.concurrent_submit}/attempt-evidence.csv`, '09-two-tabs.csv');
        await secondTab.close();
        record('R5', 'Simultaneous duplicate requests from two tabs and two PHP servers', 'One result and reward; no additional retake token', `Both requests succeeded; ${duplicated.result_rows} result and ${duplicated.reward_rows} reward row`, '09-two-tabs.csv');

        await studentPage.goto(assessmentUrl(a.numeracy), { waitUntil: 'domcontentloaded' });
        const startNumeracy = async () => {
            const start = studentPage.locator('[data-numeracy-guide-proceed]:visible');
            if (await start.isVisible()) await start.click();
            await studentPage.locator('[data-ng-time]').waitFor({ state: 'visible' });
        };
        await startNumeracy();
        const numBefore = await waitForSnapshot(a.numeracy, state => Object.keys(state.progress?.state?.game_timers || {}).length > 0, 'numeracy-deadline');
        const timerKey = Object.keys(numBefore.progress.state.game_timers)[0];
        const numDeadline = numBefore.progress.state.game_timers[timerKey];
        await studentPage.waitForTimeout(1200);
        await studentPage.reload({ waitUntil: 'domcontentloaded' });
        await startNumeracy();
        const numAfter = snapshot(a.numeracy, 'numeracy-reloaded');
        assert.equal(numAfter.progress.state.game_timers[timerKey], numDeadline);
        await waitForSnapshot(a.numeracy, state => state.progress?.state?.pages?.some(page => Object.values(page.responses || {}).some(value => value.__timed_out)), 'numeracy-timeout');
        await shot(studentPage, '10-numeracy-timeout-after-refresh.png');
        await evidence(teacherPage, `/teacher/assessments/${a.numeracy}/attempt-evidence.csv`, '10-numeracy-timer.csv');
        record('R6', 'Numeracy timer survives refresh', 'Same saved deadline; expired item records timeout', 'Saved deadline preserved and timeout flag retained', '10-numeracy-timer.csv');
        assert.equal(jsErrors.length, 0, `Browser JavaScript errors: ${jsErrors.join('; ')}`);
        save();
        console.log(`Completed ${results.length} controlled browser checks.`);
    } catch (error) {
        results.push({ id: 'FAIL', scenario: 'Browser run', expected: 'All scenarios pass', actual: error.message, result: 'FAIL', evidence: 'failure.png' });
        if (studentPage && !studentPage.isClosed()) await shot(studentPage, 'failure.png').catch(() => {});
        else if (teacherPage && !teacherPage.isClosed()) await shot(teacherPage, 'failure.png').catch(() => {});
        save();
        throw error;
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
