# Classification Conflict Review and Assessment Interruption Evidence

This guide explains the system update and where to collect evidence for the two panel suggestions. The screens described below become available after this update and its migration are deployed. Use dedicated test accounts and test assessments when collecting manuscript screenshots.

## What changed

- The formula-based assessment classification remains authoritative. A differing ML label is displayed as a disagreement requiring teacher review; the system does not force the two labels to agree.
- The assessment owner can record a review reason. The record includes the teacher's internal ID, UTC time, assessment revision, and before/after official and ML snapshots.
- Correcting oral observations requires a reason, recalculates the official result, marks previous predictions outdated and attempts to refresh the ML prediction. A slow response for an earlier correction cannot become current. Failure to obtain ML does not undo the saved correction.
- Saved predictions made before this tracking was introduced require refresh to verify their inputs. Their historical values are retained.
- Numeracy uses its existing project-defined score bands. Teachers can review the evidence and record their decision; this page does not assign an arbitrary replacement level. Oral measurement corrections remain in the existing Literacy Scoring form.
- Question deadlines are saved as soon as they start. Numeracy keeps a deadline for each worksheet item, including across refreshes. Server saves retain previously recorded Numeracy deadlines instead of extending them.
- Reading elapsed time is preserved and paused on normal page exit/reload. Returning to a question uses its existing wall-clock deadline, so time away does not give a new question allowance. These are separate timers.

## Collect classification evidence through the teacher interface

1. Sign in as the teacher who created the test assessment.
2. Open **Reports**, select the test student, and expand the assessment result. The same entry is available from the student's teacher detail page.
3. Select **Review classification** beneath the official result.
4. Capture the page showing the official classification, ML prediction, model name, and disagreement message.
5. Check the saved answers/observations. For an oral correction, select **Review or correct oral observations**, correct word count/miscues/time, explain the reason and select **Save scoring**.
6. Return to the classification review page. Capture the recalculated official result and the current or outdated ML status.
7. Enter the evidence checked and the review reason, then select **Record teacher review**. Capture the reviewed message and history.
8. Select **Download review evidence CSV**. It contains the before/after classifications, percentage, model name, reviewer record ID, reason, revision and UTC timestamp. It excludes names, email addresses, answer text and service credentials. Check the free-text reason for personal details before using it in the manuscript.

Useful screenshots are: disagreement before review; reviewed disagreement with the official result retained; corrected oral observations and their history; and an unavailable refresh showing that the official result is still saved.

## Collect interruption evidence through the teacher interface

1. Open the test assessment as the test student. This creates an attempt; do not submit it yet.
2. In the teacher account, open **Assessments**. Select **Download attempt evidence** on that assessment. Save it as `before-interruption.csv`.
3. Perform one interruption scenario at a time: refresh; close/reopen; disconnect/reconnect; lose a submission response then retry; or submit the same attempt from two tabs.
4. Return to the teacher's assessment list and download the CSV again. Rename each download for its scenario and stage, for example `after-reconnect.csv` or `after-submit-retry.csv`.
5. Capture the student's restored screen, saved answers/status, timer and final result. Capture the corresponding CSV rows.

| CSV field | What to compare |
| --- | --- |
| `progress_id`, `attempt_number` | Resume should use the same attempt; reopening alone should not create another attempt. |
| `revision`, `answered_item_count` | The latest accepted work should remain; an older autosave should not replace it. |
| `reading_seconds`, `timer_status` | Reading elapsed time is preserved; normal page exit/reload pauses it. |
| `question_deadline_ms` | A Literacy question retains its original deadline. This is an absolute time, not seconds remaining. |
| `worksheet_timer_count`, `earliest_worksheet_deadline_ms` | Numeracy item deadlines remain in saved state; refresh should not give the item a new allowance. |
| `submission_id`, `result_rows_for_attempt` | Retrying the same completed submission should return the existing result and retain one result row. |
| `reward_rows_for_result`, `reward_coins_for_result` | A duplicate submit should not create another reward or pay again. |
| `reward_coins_for_assessment` | Cumulative assessment rewards remain subject to the existing cap and improvement rules. |
| `retake_tokens_remaining` | A duplicate request should not consume another retake token. |

The classification review page also provides **Download attempt evidence**, filtered to that student's assessment. The assessment-list export covers attempts on the selected teacher-owned assessment. Use an assessment assigned only to your controlled test accounts to keep manuscript evidence focused.

Local recovery is tied to the same browser profile and its available local storage. Work already synced to the server can be restored there. Closing a browser while offline does not make every application page available offline; reconnect before reopening the page. The tests must distinguish these situations rather than claiming universal offline operation.

## Where to inspect the database

This update adds `classification_reviews`, `assessment_submissions.classification_revision`, and prediction revision/refresh/invalidation columns. Include these in the updated ERD. The earlier source-review ZIP pinned to `a5a92cf` remains a snapshot of the preceding release.

In Adminer, select the correct database and table, then click **Select data**, not **Show structure**.

| Table | Relevant evidence |
| --- | --- |
| `classification_reviews` | Teacher/revision/action/reason, timestamps, `before_state` and `after_state` JSON. |
| `assessment_submissions` | Official saved counts and Phil-IRI JSON, attempt number, submitted time and `classification_revision`. |
| `ml_predictions` | Saved model label, input snapshot, confidence, `source_revision`, `recorded_at`, `invalidated_at` and reason. |
| `assessment_progress` | Same attempt key/number, accepted revision, saved answer/timer state and linked submission. Keep attempt keys out of manuscript screenshots. |
| `worksheet_attempts` | Saved worksheet responses, review status and score. |
| `practice_coin_transactions` | Assessment-linked reward records and amounts. |
| `assessment_retake_requests` | Approved and remaining retake allowances. |

Prefer the new CSV buttons for collection. If database screenshots are necessary, filter to your test record IDs and hide personal details, session data, password columns, tokens and application keys.

## Suggested manuscript test table

| Test ID | Scenario | Expected result | Actual result | Pass/Fail | Evidence file |
| --- | --- | --- | --- | --- | --- |
| C1 | Official and ML classifications disagree | Official result retained; teacher records evidence and reason | Enter the observed outcome | Enter actual status | Review CSV and screenshots |
| C2 | Teacher corrects oral observations | Official result recalculated; old ML invalidated; fresh prediction uses current inputs | Enter the observed outcome | Enter actual status | Correction/refresh history |
| C3 | ML unavailable during correction | Correction remains saved; old ML marked outdated | Enter the observed outcome | Enter actual status | Review CSV and status screenshot |
| I1 | Refresh during reading | Elapsed time retained, reading timer paused and attempt unchanged | Enter the observed outcome | Enter actual status | Before/after attempt CSV |
| I2 | Offline answer, close, reconnect and reopen | Local answer restored and synced to the same attempt | Enter the observed outcome | Enter actual status | Before/after attempt CSV |
| I3 | Refresh during a timed question | Original question deadline retained; timeout recorded when expired | Enter the observed outcome | Enter actual status | Timer/answer evidence |
| I4 | Submission response lost, then retry | Same result returned; no duplicate reward | Enter the observed outcome | Enter actual status | Result/reward counts before and after |
| I5 | Duplicate submissions from two tabs | One result and reward for the same attempt | Enter the observed outcome | Enter actual status | Attempt CSV and test log |
| I6 | Numeracy refresh | Original saved item deadline retained | Enter the observed outcome | Enter actual status | Numeracy timer CSV |

Report observed results only. Functional test cases, synthetic accounts, injected ML responses and screenshots from the local verification are software evidence. They are not collected pupil research data, model-accuracy findings, or measured learning gains.

## Reproduce the controlled browser run locally

The runner uses a fresh database whose name starts with `pgaals_evidence_` and ends with `_testing`, two PHP servers on ports 8097/8098 and a controlled response fixture on port 8099. It never trains a model or loads pupil data. Its stub deliberately returns a conflicting label and an unavailable response so those handling paths can be tested reliably. Existing application databases and the original `.env` are not changed.

Requirements: PHP 8.3+, current Composer dependencies, running local MySQL with permission to create/drop a disposable database, Node, Python and Google Chrome. Build the current frontend first. Install Playwright in private local tooling if needed:

```powershell
npm install --prefix storage/app/qa-browser --no-save playwright
npm run build
powershell -ExecutionPolicy Bypass -File scripts/verify-classification-recovery.ps1 -Php 'C:\path\to\php.exe' -Python 'C:\path\to\python.exe'
```

The runner writes CSV/JSON results, teacher-exported evidence and screenshots under `shareable/classification-recovery-evidence/<UTC run timestamp>/`. It stops only its own local processes and removes its temporary database by default. `-KeepTestDatabase` retains the controlled database for inspection; clean it up later using the guarded fixture helper. Runtime keys and test-login credentials remain in ignored local storage and must not be copied into manuscript evidence.

Automated source checks are in `tests/Feature/ClassificationReviewTest.php`, `tests/Feature/WorksheetInterruptionTest.php`, the existing progress/reward tests, and `tests/Browser/classification-recovery.cjs`. The latest measured results and their local/live scope should accompany any manuscript table.
