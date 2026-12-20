# Adviser Recommendations: Registration, Rewards and Learning Evidence

Implemented for AI-PGAALS on December 14, 2026.

## What changed

| Area | Behavior |
| --- | --- |
| Student self-registration | School Student ID, full name and section must match an unused school enrollment record. Registration still creates a pending account. |
| Identity duplication | Student IDs are stored as strings, trimmed and converted to uppercase. Database uniqueness and a locked enrollment claim prevent an ID being registered twice. Leading zeroes are preserved. |
| Staff enrollment list | Approved teachers manage their own section; administrators manage all sections. Registered entries cannot be removed from this list. |
| Existing accounts | Accounts retain access. Staff can link their actual Student ID through the enrollment list without replacing the account or its results. |
| Account corrections | Authorized changes to a linked account's name or section update its enrollment record while retaining the Student ID. |
| Teacher/admin account creation | New student accounts require a Student ID and create or claim the matching enrollment record. Teacher account registration does not require a Student ID. |
| Retake coins | First result receives its eligible reward. Later attempts receive only an increase in entitlement, with a 35-coin ceiling per student and assessment. Repeated equal or lower scores receive zero. |
| Existing coins | Previously issued coins and purchases are preserved. Existing rewards count toward the ceiling before any new reward is calculated. |
| Oral reading confirmation | Student-recorded word marks remain visible in the score history, but new rewards and leaderboard entries require the assessment owner's teacher review. A corrected teacher grade can top up the existing reward within the same ceiling. |
| Leaderboard | Teachers explicitly designate fixed assessments. Rankings use each student's best official percentage per designated assessment. Coins, XP, number of retries and raw point totals do not increase rank. |
| Missing results | Every student in a ranking has the same assessment denominator. Missing or unscored results contribute zero; at least one scored result is needed to appear. |
| Ranking scope | All Sections includes designated assessments assigned to everyone. A section ranking also includes designated assessments assigned to that section. Both subjects, Literacy and Numeracy filters are available. |
| Automatic literacy retakes | Prefer questions not present in the student's earlier submissions, within each required difficulty band. Previously seen questions can be reused when that band has insufficient unseen questions. |
| Progress evidence | Student Dashboard and Teacher → Students → student profile display first/latest scores and teacher-linked follow-up comparisons separately from rankings. |

## Setup after deployment

1. Deploy the changed source and rebuilt assets using the normal deployment process.
2. Run the additive migration on that server before serving the new application code:

   ```sh
   php artisan migrate --force
   php artisan optimize:clear
   ```

   Use the normal maintenance/deployment mechanism to avoid requests reaching new code before migration completes. The migration adds `users.student_number`, `student_enrollments`, and `assessments.leaderboard_enabled`. It does not invent student identities or reset historical rewards.

3. Administrator: open **Manage Accounts → School enrollment list**. Teacher: open **Students → Manage school enrollment list**.
4. For students who have not registered, add school-issued IDs with the student's exact full name in first/middle/last order and the correct section. A student's entered name is checked without case sensitivity and with repeated spaces collapsed. This name match supports roster verification; staff still decide approval.
5. For an existing student, select **Link existing account** when adding their enrollment record, enter their current full name and section, and save the actual Student ID. Existing students do not need to register again. If an unused record was already added for that ID, remove that unused record first, then add it with the existing account selected.
6. For new students, provide their roster details, have them register, then review their pending account through existing teacher/admin approvals. A rejected request remains associated with its ID and should be resolved by staff, rather than by creating another identity.
7. Teacher: open **Created Assessments → Include in rankings** on each appropriate fixed assessment. Existing and newly created assessments start excluded until the teacher selects them. Use the same intended assessment set for classmates. Automatic question sets remain excluded because their questions/difficulty can differ among students.
8. To document learning progress, open a student's result in the teacher student profile, record an intervention/practice plan, and link a follow-up assessment. For a different assessment, record how its skills and difficulty are comparable. The new evidence table displays this explanation and the recorded comparison.

## Ranking calculation

```text
Assessment contribution = highest recorded official percentage for that assessment
Missing assessment contribution = 0
Ranking score = sum of assessment contributions / designated assessment count
```

Example: three designated assessments; a student scores 80%, 60%, and has one incomplete assessment. Ranking score = `(80 + 60 + 0) / 3 = 46.67%`. Repeating the first assessment at 80% leaves the ranking unchanged. Improving it to 90% changes the ranking to 50%; the earlier 80% is replaced, not added.

The displayed completed-assessment average is separate from ranking score. A ranking includes the same missing-work denominator for everyone. Rankings are calculated at the selected subject/section scope. Adding or removing designated assessments changes that ranking's common assessment set. This is not a time-limited leaderboard season.

## Coin calculation

```text
Eligible reward = 10 coins for scores <= 75%
                 20 coins for scores > 75% and <= 90%
                 35 coins for scores > 90%

New coins = max(0, eligible reward - coins already issued for this assessment)
```

These are the existing reward bands, applied to the official rounded score. They are gamification rules, not Phil-IRI or Numeracy proficiency thresholds.

| Attempt | Score | Eligible total reward | New coins |
| --- | ---: | ---: | ---: |
| First | 40% | 10 | 10 |
| Improved retake | 80% | 20 | 10 |
| Improved retake | 95% | 35 | 15 |
| Repeated result | 95% | 35 | 0 |
| Lower result | 60% | 10 | 0 |

Wallet spending does not reset reward entitlement. Rewards are serialized using the student row lock and recorded once per submission. Zero-coin attempts are also recorded so retrying a request cannot claim it later. Separate teacher-assigned practice missions retain their existing reward rules and do not contribute to leaderboard rank.

## Interpreting progress

- Oral reading uses word-reading percentage (WRP); no comprehension question is added to the oral-reading workflow.
- Silent reading and numeracy use their official scored-answer percentages.
- First/latest history is grouped by the same assessment. A score difference is expressed in percentage points.
- Teacher-linked comparisons use the existing intervention follow-up checks and the first submitted follow-up result after the teacher linked it. They do not select the best follow-up retrospectively.
- Numeracy follow-ups may use a different worksheet of the same assessment type when the teacher records equivalent skills and difficulty as the comparison basis. A matching subject/type is an eligibility check, not automatic validation of equivalent difficulty.
- Scores, leaderboard ranks and ML predictions alone do not prove learning gains. Familiarity with repeated questions, different test difficulty and other assistance can affect results. Teachers should use fresh comparable assessments and review the evidence.
- The question bank preference cannot guarantee all-new questions when the bank is exhausted. Fixed tests and fixed numeracy worksheets retain their authored content; create a comparable new assessment for an independent follow-up.

## Main implementation files

- `app/Support/StudentEnrollmentRegistration.php` — roster matching and atomic Student ID claim.
- `app/Http/Controllers/Teacher/EnrollmentRosterController.php` — enrollment list access and management.
- `app/Support/AssessmentCoinRewards.php` — cumulative reward ceiling and retake top-ups.
- `app/Support/StudentLeaderboard.php` — common assessment set and percentage ranking.
- `app/Http/Controllers/Teacher/LeaderboardAssessmentController.php` — teacher designation.
- `app/Support/AdaptiveQuestions.php` — unseen-question preference for automatic literacy retakes.
- `app/Support/LearningEvidence.php` and `resources/views/components/learning-evidence.blade.php` — history and follow-up evidence.
- `database/migrations/2026_12_14_000001_add_verified_enrollment_and_ranked_assessments.php` — additive schema update.

## Validation

Focused tests cover roster matching and access boundaries, approval, duplicate IDs, existing account linking, reward top-ups and duplicate submissions, wallet spending, ranking normalization and missing work, subject/section scope, teacher designation, automatic retake questions, and baseline/follow-up rendering.

Completed local verification:

- Full Laravel suite: **471 tests passed, 13,573 assertions**.
- Production asset build: passed.
- Browser checks: registration, school enrollment list, leaderboard, student progress, and teacher ranking controls at **375px and 1366px**; no horizontal page overflow or JavaScript errors on these rendered test pages.
- Additive migration: applied successfully to the local application database.
- Formatting and whitespace checks: passed.

The live deployment has not been changed by this implementation task. Deployment still requires the migration above and staff setup using actual school records.

Run the Laravel suite against the configured **testing database**, never production:

```sh
php artisan test
npm run build
```
