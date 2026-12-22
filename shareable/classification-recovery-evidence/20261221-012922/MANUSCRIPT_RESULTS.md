# Functional Verification of Classification Review and Assessment Recovery

Local verification completed on December 21, 2026. The implementation was tested using dedicated, synthetic teacher/student accounts and disposable local MySQL databases. This report records controlled software behavior. It does not report pupil learning gains or ML model accuracy.

## Method and interpretation

The verification examined how the system presents disagreements between a formula-based classification and a supplementary ML prediction, how an assessment owner records review/correction decisions, and how assessment state behaves after interruption and retry. The browser checks used two independent PHP servers sharing one controlled database, so duplicate submissions could reach the backend through separate server processes.

Model responses were deliberately supplied by a local controlled fixture. It returned an Independent label to exercise disagreements and returned HTTP 503 for one specified synthetic correction to exercise unavailability. These injected responses test handling and recovery; their confidence value is not an empirical accuracy finding. Screenshots show accounts and assessments explicitly labelled as tests.

The formula-based classification remained authoritative. Teacher confirmation/correction of oral observations recalculated the result, recorded the reason and before/after snapshots, invalidated earlier predictions and attempted a refresh. When refresh was unavailable, the corrected result remained saved and the previous prediction was marked outdated. A reviewed disagreement could remain visible without changing either label solely to force agreement.

## Automated verification

| Check | Observed result |
| --- | --- |
| Application regression suite | 525 tests passed; 13,940 assertions |
| JavaScript checks | 83 tests passed |
| Controlled real-browser scenarios | 10 passed; zero browser JavaScript errors |
| Production frontend build | Passed |
| Final focused check after layout/export adjustments | 30 tests passed; 364 assertions |

The application suite includes existing progress/reward/retake checks and the new classification, correction, stale-response and worksheet deadline cases. These totals describe software verification and must not be combined with classification accuracy, survey ratings or educational-effectiveness results.

## Controlled browser results

| ID | Scenario | Expected behavior | Observed behavior | Status |
| --- | --- | --- | --- | --- |
| C1 | Conflicting prediction reviewed; official result retained | Official Frustration; ML Independent; one teacher review | Both labels retained and one review exported | PASS |
| C2 | Teacher review on mobile | No horizontal page overflow | 375px view fits; history scrolls within its table | PASS |
| C3 | Teacher correction refreshes ML inputs | Corrected 97% official result and a current prediction | Correction history exported; comparison status matching | PASS |
| C4 | Correction retained during ML outage | Corrected 95% official result; previous ML marked outdated | Correction history exported; comparison status outdated | PASS |
| R1 | Reading timer survives reload | Elapsed time retained and timer paused on page exit | Paused at 00:01; no elapsed reset | PASS |
| R2 | Offline answer, page close, reconnect and reopen | Local answer restored and synced to same attempt | Two answers retained; one progress row; zero completed results | PASS |
| R3 | Question deadline survives refresh and expires | Original deadline retained; expired question recorded TIMEOUT | Same deadline verified; timeout saved | PASS |
| R4 | Submission commits but its response is lost; retry saving | Same result returned; no extra rewards or attempt consumed | One result and one reward remain; 35 coins unchanged | PASS |
| R5 | Simultaneous duplicate requests from two tabs and two PHP servers | One result and reward; no additional retake token | Both requests succeeded; 1 result and 1 reward row | PASS |
| R6 | Numeracy timer survives refresh | Same saved deadline; expired item records timeout | Saved deadline preserved and timeout flag retained | PASS |

## Database checks for retries and duplicates

| Stage | Result ID(s) | Result rows | Reward rows | Assessment reward coins |
| --- | --- | --- | --- | --- |
| Submission committed, response deliberately lost | 4 | 1 | 1 | 35 |
| Same submission retried | 4 | 1 | 1 | 35 |
| Same attempt submitted through two tabs/server processes | 5 | 1 | 1 | 35 |

The lost-response retry retained the same result identifier and reward amount. The two-server test produced one result and one reward for the attempt. This browser scenario used the initial allowance; the existing backend retake test separately verifies duplicate submissions when an approved retake token is consumed.

## Timer and recovery observations

- Normal page exit/reload retained elapsed reading time and restored the reading timer in its paused state.
- Work answered while offline, followed by page close, reconnection and reopening, was restored from the same browser's local backup and synced to the original attempt.
- The original Literacy question deadline was retained across refresh. Expiry recorded TIMEOUT. Moving to another question legitimately starts that next question's deadline.
- Numeracy item deadlines survived refresh; an expired item retained its timeout flag. This update does not claim that browser-clock deadlines are tamper-proof or that application pages are universally available offline.
- Reopening saved work retained one progress record. Existing tests also verify that delayed older autosaves do not replace newer accepted revisions.

## Evidence and collection points

The source files in this folder are actual outputs from the passing local run:

- `browser-results.csv` and `browser-results.json`: per-scenario results.
- `database-snapshots.json`: controlled before/after states and count checks; no authentication keys are included.
- `01-conflict-review.csv` and `04-oral_*.csv`: downloaded through the new teacher review export.
- `06-*.csv`, `07-question-deadline.csv`, `08-*.csv`, `09-two-tabs.csv`, `10-numeracy-timer.csv`: downloaded through the teacher attempt-evidence export.
- PNG files: unedited screenshots of the controlled test screens.
- `COLLECTION_GUIDE.md`: step-by-step collection instructions, database table names and repeatable test procedure.

After deployment, teachers can collect their own evidence from **Reports → Student → Assessment → Review classification → Download review evidence CSV**, and **Assessments → Download attempt evidence**. Use dedicated test assessments/accounts; check free-text notes and screenshots for personal details before manuscript use.

## Deployment and manuscript scope

These changes were implemented and tested locally. The local additive migration was applied after a private database backup, preserving existing account, submission and reward-row counts and the existing application key. The new revision has not been pushed or verified on the live server in this task. Repeat the important scenarios on staging/live test accounts after deployment and identify the environment and date in the manuscript.

Suggested manuscript wording:

> Controlled functional tests verified classification review and assessment recovery in the local development environment. The formula-based assessment result remained authoritative when a supplementary ML prediction differed. Teacher corrections were recorded with reasons and before/after evidence, and outdated predictions were refreshed or clearly marked unavailable. Interruption-and-retry scenarios preserved the tested saved state and prevented duplicate results and rewards for repeated submissions. These findings describe the tested software workflows and do not establish predictive accuracy or educational learning gains.
