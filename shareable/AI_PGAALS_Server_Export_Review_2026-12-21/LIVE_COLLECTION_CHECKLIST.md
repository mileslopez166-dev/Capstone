# Live Evidence Collection After Deployment

This is a collection plan, not a completed live test report. The supplied database CSVs were reviewed read-only; no live interaction tests were performed.

1. Verify the intended release on the real server and complete its backed-up release/migration procedure. Compare the current migration list; the supplied export was missing the December 14, December 19 and December 21 additions. Retain the original application key and database. Never import these full exports over production just to run this audit.
2. Use dedicated test student and teacher accounts, not existing pupil accounts, for intentional disconnections and concurrent submissions.
3. For real classification examples, use the private record locator on the project owner's machine. Its case labels match C01-C05 and R01-R06 in the report. Keep it out of the manuscript and shared ZIP.
4. Teacher -> Reports -> student -> result -> Review classification: inspect official evidence, confirm/correct oral observations if needed, refresh the supplementary model, enter a review reason and download the review evidence CSV. A prediction may continue to disagree; retain the official formula-based result and record the review outcome truthfully.
5. Teacher -> Assessments -> Download attempt evidence: capture a CSV before and after each controlled test below, plus a screenshot and the actual time. Use the same browser profile for local recovery. Reconnect before reopening an application page after an offline close.

| Test | Scenario | Required comparison | Actual result | Status |
| --- | --- | --- | --- | --- |
| C1 | Review disagreement | Official level, ML label/version, reason, revision, before/after history | Not collected on live server | Pending |
| C2 | Correct oral scoring | Corrected official WRP/level, old prediction invalidated, new inputs/label or unavailable status | Not collected on live server | Pending |
| I1 | Refresh while reading | Same attempt; elapsed time retained and paused on normal reload | Not collected on live server | Pending |
| I2 | Offline answer, close, reconnect, reopen | Same attempt; locally saved answer restored then synchronized | Not collected on live server | Pending |
| I3 | Refresh timed Literacy question | Same question deadline; timeout if expired | Not collected on live server | Pending |
| I4 | Lose submission response, retry | Same result ID; one result and one reward row; unchanged paid coins | Not collected on live server | Pending |
| I5 | Submit from two tabs concurrently | One result and reward for same attempt; no extra retake consumption | Not collected on live server | Pending |
| I6 | Refresh timed Numeracy game | Same saved item deadline; timeout if expired | Not collected on live server | Pending |

For I4, a successful ordinary submit followed by a page refresh does not simulate a committed response that was lost. Record precisely how the interruption was induced. Screenshots should hide names, emails, real school IDs, attempt keys and tokens. Teacher review notes should not contain names or sensitive free text.

The prior local automated evidence package is separate. It used controlled test accounts and injected ML responses. Do not relabel those results as live tests or real model predictive accuracy.
