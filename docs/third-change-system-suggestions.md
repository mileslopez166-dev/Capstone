# Third Change — Learning Support and Panel Suggestions

Prepared December 19, 2026. This change adds system features alongside the current Decision Tree proficiency predictions and Hybrid recommendations. It does not replace either algorithm.

This file separates implemented system work from manuscript, research and school-governance requirements. The original manuscript and presentation files have not been edited or deleted.

## Change names

- **First Change:** verified school registration, leaderboard safeguards, reward limits and learning evidence. See [First Change guide](adviser-registration-leaderboard-guide.md).
- **Second Change:** password-recovery interface, write-request rate limits and Python API authentication. See [Second Change checklist](panel-compliance-security-checklist.md).
- **Third Change:** the learning-support additions described below.

## System features

| Panel suggestion | Third Change implementation | Scope / remaining work |
| --- | --- | --- |
| Adaptive mathematics branching | Adaptive Practice selects the next due, unlocked item nearest the learner's estimated ability in either Numeracy or Literacy. Correct and incorrect answers update the estimate on the server. | This is a new practice module. Existing published assessments, fixed Numeracy worksheets, official scores and AI predictions retain their scoring workflows. Teachers must supply an adequate Numeracy practice bank. |
| Deterministic Rasch / IRT engine | Dichotomous 1PL probability, bounded MAP learner estimates, local regularized item estimates, and saved response traces. | Initial difficulty bands are **provisional author settings**. Local item estimation requires a connected bank, 20 learners, five items, ten different learners per item and both response outcomes per item. These are project guardrails, not established validity criteria. Formal item-fit, dimensionality, local-independence, fairness and external validation remain required. |
| Exact reading measures | Retains WRP and comprehension formulas; adds miscue percentage and WCPM when actual errors and time are recorded. Teacher-authored Literal / Inferential tags produce a separate answer-based breakdown. | Untagged questions are not guessed or assigned skill scores. No recorded time means no WCPM. WCPM is supplementary; it does not introduce a new reading-level cutoff. Existing oral tasks without comprehension questions continue to use word reading. |
| Spaced repetition | SM-2-style review scheduling: one day, six days, then previous interval × easiness; failed items return in one day. | Server correctness maps to quality 4 / 1. This is a project adaptation of SM-2, not a pupil self-rating or a claim of proven retention gains. Repeat clicks cannot create duplicate reviews or advance a future due date. |
| Curriculum prerequisite mastery tree | Teachers enter competency nodes, source references, same-subject prerequisites and assessment mappings. Cycles and cross-teacher edges are rejected. Student starts of mapped advanced work require prerequisite mastery. | Threshold: at least 80% on five distinct practice items or a confirmed mapped assessment with at least five questions. Teacher-assisted assessment can still establish a baseline. No official MATATAG codes or endorsements are invented. Existing unmapped assessments have no new gate. |
| Achievement points, streaks and badges | One successful award per different assessment, daily streak multiplier capped at 2×, and four explicit milestone criteria. | Achievement points are separate from spending coins and official grades. Eligible results: actual 80% on at least five questions, or teacher-confirmed Independent oral word reading. Retakes do not create another award for the same assessment. |
| Teacher class diagnostics | Class competency evidence, mastery counts, averages, confirmed oral miscue totals and word-reading distributions; actual adaptive-response and review-date traces. | Teachers see their own assessment evidence and their section's competency summary. Missing evidence stays missing. Miscue *types* cannot be inferred from a total error count. |
| Voice narration | Listen / Stop controls on practice passages using installed local browser voices. | Availability depends on the pupil's device. The controls do not narrate graded reading assessments or send passages to an external speech service. |
| Offline worksheets | Authorized blank worksheet PDF downloads from teacher learning diagnostics and worksheet results, preserving original pages and source credits. | Pupils can print or use paper offline and return work to their teacher. This does not add offline login, automatic checking or background score synchronization. |
| Session-duration reminder | Nonblocking eye-break reminder after approximately 20 active minutes, retained across navigation, with break and five-minute reminder controls. | No forced logout, discarded answers or automatic test submission. Hidden / unfocused / idle tabs do not continue accumulating active time. Returning after at least 30 minutes away starts a fresh counter. |
| Child-friendly interface | New practice controls and navigation targets at least 48px high, high-contrast answer states, keyboard focus and reduced-motion support. | This is not a claim that every legacy game control has received a complete accessibility audit. |
| Student identity protection | Public account labels use school Student IDs or a legacy learner code. The migration moves existing student names to an encrypted identity crosswalk and encrypts school roster names. Authorized school staff can use names in the private enrollment list. | This is **pseudonymization**, not full anonymization or a legal compliance certification. Emails remain needed for the existing login workflow. Historical notifications, profile-change requests, prior exports and backups need a separate retention/privacy review. Preserve the existing `APP_KEY`; changing it prevents recovery of encrypted names. |
| Live defense demonstration | Teacher-only synthetic Rasch adaptation and review-schedule demonstration. | Clearly labeled made-up examples; it never writes student results, calibration evidence, grades or rewards. |

## Where to find the features

- **Teacher → More → Learning diagnostics** (`/teacher/learning`): competency paths, assessment mappings, fresh Literacy / Numeracy practice items, diagnostics and local item estimation.
- **Student → Activities → Adaptive Practice** (`/student/learning`): practice item, scheduled reviews and learning milestones. Also linked from Practice Missions and Numeracy worksheet results.
- **Teacher → Learning diagnostics → Open defense demonstration** (`/teacher/learning/demo`): synthetic correct / incorrect responses and remembered / forgotten review examples.
- **Create Literacy Assessment → each question → Comprehension skill:** optionally tag Literal or Inferential. Saved question snapshots preserve the tag used for that attempt.
- **Worksheet results → Download blank worksheet PDF:** authorized educational copy and offline-use instructions.
- **School Enrollment List:** the restricted Student ID / legal-name crosswalk. Ordinary learner pages use the ID label.

## Formulas actually implemented

| Measure | Formula / rule |
| --- | --- |
| Rasch probability | `P(correct) = 1 / (1 + exp(-(theta - b)))` |
| Learner estimate | Maximize `sum(y*log(P) + (1-y)*log(1-P)) - theta^2/8`; bounded Newton steps; `theta` constrained to `[-4, 4]`. Uses the latest response per distinct item, with separate teacher / subject scales. |
| Initial difficulty | New items: Easy `b=-1`, Middle `b=0`, Difficult `b=1`. Imported completed Literacy questions use their saved author bands. All remain provisional until locally estimated. |
| Local item estimation | Alternate regularized learner / item updates on real responses, center item difficulties at zero, save the dataset counts and status. No sufficient evidence means no parameter change. It is not a held-out predictive-accuracy evaluation. |
| Word-reading percentage (WRP) | `(words - errors) / words * 100` |
| Miscue percentage | `errors / words * 100` |
| Reading rate | `words / seconds * 60` WPM |
| Words correct per minute | `(words - errors) / seconds * 60` WCPM |
| Comprehension | `correct / questions * 100`; skill breakdown uses only questions explicitly tagged for that skill. |
| Review intervals | First success: 1 day; second: 6 days; later: `ceil(previous_interval * easiness)`; failure: 1 day and repetition count reset. |
| SM-2 easiness | `max(1.3, EF + 0.1 - (5-q)*(0.08 + (5-q)*0.02))`; project mapping `q=4` correct, `q=1` incorrect. |
| Mastery | Unrounded score `>=80%` and at least five distinct items / assessment questions. |
| Achievement points | `round(10 * min(2, 1 + 0.1*(consecutive_eligible_days - 1)))`, awarded once per different eligible assessment. |

## Manuscript / research / governance requirements — separate work

These items require actual records, decisions, approvals or collected research data. System code cannot establish them.

- **Study framing:** discuss the proposed “Psychometrically Calibrated Gamified Diagnostic & Mastery Learning System” framing with the adviser. Describe implemented Rasch components as provisional/local estimates until proper psychometric validation is complete; do not claim calibrated diagnostic validity from the formula alone.
- **Curriculum validation:** obtain signed content validation and actual MATATAG / Phil-IRI mapping from qualified DepEd master teachers. Record the District Supervisor / reading-coordinator endorsement for Tomas Oppus / Bontoc when actually obtained.
- **Learning gains:** collect paired pre-test and post-test scores across at least two Grade 6 sections. Calculate Hake's normalized gain and perform an appropriate paired analysis with assumptions and effect-size reporting. Do not present significance or causal gains without data and a defensible research design.
- **Consent and ethics:** append actual signed parental consent and approved ethics/privacy protocols to Appendix G. Obtain appropriate school guidance for consent, access, retention and learner information.
- **Title page:** verify First Semester, A.Y. 2026–2027 and the university's official college/faculty name against school records.
- **Presentation file:** identify and replace the incorrect Group 3 slide deck only after confirming the specific file. No unrelated repository files were deleted for this change.
- **Evidence updates:** replace old screenshots and descriptions only after the final deployment and actual verification. Distinguish system functional tests, ML classification metrics, ranking metrics, psychometric validation and educational-effectiveness findings.

## Activation and verification

Before deploying, back up the database securely and retain the existing `APP_KEY`. Follow the [Deployment Preparation Guide](deployment-preparation-guide.md). The prepared image supplies PHP 8.3, updated dependencies and built assets; a release service makes an additional private SQL backup and runs migrations before new web and queue services start. Third Change has no new external API credential beyond the service authentication already introduced in Second Change.

The migration adds learning tables and the encrypted identity crosswalk without replacing student account IDs or assessment results. Its rollback restores names before removing the crosswalk. Protect the database and key backups under the school's access policy.

Teachers should then enter actual competency references, review the prerequisite mappings, add a varied Numeracy practice bank, and verify one authorized worksheet download. Formal school validation remains separate from these steps.

Verified locally:

- **500 application tests passed**, with **13,802 assertions**. Coverage includes grading, roles, submissions, existing AI integration, new practice rules, mastery gates, review idempotency, calibration guardrails, identity storage and PDF authorization.
- **18 browser cases passed:** Student Practice, Teacher Diagnostics and the demonstration at 375px, 768px and 1366px, in light and dark themes. Checks cover overflow, new control sizes, reachable teacher headings, reminder persistence/dismissal, local-voice narration and fallback, and interactive demo behavior.
- Asset build, Blade compilation, route caching and whitespace checks passed. The local migration was applied and identity preservation / unchanged assessment-submission count were verified.
- Docker image building and the live server were not verified in this workspace.

Verification records are in `storage/logs/third-full-tests.log` and `storage/app/third-ui-results.json`. They are functional verification evidence and do not establish educational effectiveness. This change has not been merged or deployed.

The initial December 19 locked-dependency audit reported **166 advisory entries across 20 packages**; the initial December 20 production-only audit reported **160 entries across 18 packages**. The earlier total of 70 was a counting error and has been corrected. Subsequent deployment preparation updated affected dependencies: final Composer, npm and pinned Python runtime audits report **zero known vulnerabilities**. The latest local run passed **512 Laravel tests / 13,843 assertions**, **19 Python tests**, and repeated **18 learning + 24 recovery browser cases**. These are successive checkpoints, not additive totals. See [Deployment Readiness Review](deployment-readiness-review.md) for records and remaining container/staging checks. No merge or live deployment has been performed.

## References

- [DepEd Phil-IRI 2018 Manual](https://lrmds.deped.gov.ph/detail/13908) and [DepEd Order 14, s. 2018](https://www.deped.gov.ph/wp-content/uploads/2018/03/DO_s2018_014.pdf).
- [DepEd Learning Resource Portal: MATATAG curriculum guides](https://sites.google.com/deped.gov.ph/deped-lrportal/others-learning-resources/matatag-curriculum-guide?pli=1).
- [Wright & Stone, Best Test Design: Rasch measurement and calibration](https://www.rasch.org/BTD_RSA/pdf%20%5Breduced%20size%5D/Best%20Test%20Design.pdf).
- [SuperMemo: original SM-2 algorithm](https://super-memory.org/english/ol/sm2.htm).
