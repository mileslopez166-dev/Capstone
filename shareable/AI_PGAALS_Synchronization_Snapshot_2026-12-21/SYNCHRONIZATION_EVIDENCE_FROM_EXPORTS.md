# Synchronization Evidence from the Supplied Database Exports

This is a read-only review of one de-identified completed Silent Reading attempt, labeled SYNC-01. It is an example found in the uploaded data, not a controlled synchronization test. Original learner, assessment, progress and result IDs are excluded.

| Item | Before test | After synchronization | After refresh or login | Observed in supplied export |
| --- | --- | --- | --- | --- |
| Result records for the attempt | Not captured | Not captured | Not captured | 1 |
| Points or EXP | Not captured | Not captured | Not captured | 1,450 total XP; 50 assessment points for this attempt |
| Coin balance | Not captured | Not captured | Not captured | 50 coins |
| Rank badge | Not captured | Not captured | Not captured | Not verifiable from supplied exports |
| Reward transaction count | Not captured | Not captured | Not captured | 1 |
| Reward coins for this attempt | Not captured | Not captured | Not captured | 10 coins |

## What the saved records establish

- One saved assessment result exists for the selected internal user, assessment and attempt number. The progress row links to that same result.
- The selected attempt has one correct answer out of eight and 50 saved assessment points. The account has 1,450 summed assessment points, which is the total XP calculation used by the current navigation component.
- One reward transaction is linked to this result and credits 10 coins. The account-wide sum of exported coin transactions is 50 coins. The 10-coin reward is not the same measure as the 50-coin account balance.
- A historical badge cannot be recovered from these exports. The current application calculates rank from leaderboard entries; the supplied assessment export does not contain the new leaderboard designation field, and no staged rank history is supplied. A badge should be captured on screen during the test.

## What remains unmeasured

No supplied column identifies a deliberate synchronization test or records an observation before the test, immediately after synchronization, and after refresh/login. Do not copy the current values into all three stages or enter zero as an observed baseline. Creation timestamps and a final saved state do not prove offline answer restoration, automatic synchronization, preservation after login, or a lost-response retry.

## Collect the missing table values

1. After deploying the pending update, use a dedicated test student and assessment. Record total XP, coin balance, rank badge, result count for the chosen attempt and reward transaction count before starting.
2. Perform the intended interruption/synchronization scenario and record how it was induced. After submission is confirmed, capture the same values and download the teacher attempt-evidence CSV.
3. Refresh or sign out and back in, then capture the same values again. Compare result and reward counts for the same attempt. Keep unrelated activity and other accounts out of this controlled test.
4. Separately simulate the server committing a submission while the confirmation response is lost, then retry the same attempt. Ordinary refresh after a confirmed submission does not reproduce that condition.

Expected behavior for the controlled test is zero result and reward rows before the first submission, then one result row and at most one corresponding assessment-reward transaction after successful completion and retry. Reward amount depends on eligibility and previous assessment payments; an additional award is not guaranteed for a repeated assessment. Do not mark these expected values as observed until measured.

## Manuscript-ready finding supported by the export

For one de-identified completed assessment attempt, the supplied database export contained one result row and one associated reward transaction. The result stored 50 assessment points, and the linked transaction credited 10 coins. At the exported snapshot, the account had 1,450 total assessment XP and a computed 50-coin balance. Because observations from before synchronization and after refresh/login were not supplied, these records establish saved-state consistency but do not independently demonstrate synchronization or interruption recovery.

## Data sources

- Result records for the attempt: assessment_submissions: same assessment, internal user and attempt number.
- Points or EXP: assessment_submissions.points: account sum and selected attempt.
- Coin balance: Sum of practice_coin_transactions.amount for the account.
- Rank badge: Calculated by the application; no saved rank/badge history for these stages.
- Reward transaction count: practice_coin_transactions rows linked to the selected submission.
- Reward coins for this attempt: Sum of practice_coin_transactions.amount linked to the selected submission.
