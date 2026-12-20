# AI-PGAALS: System Enhancements from the First to the Third Change

Prepared for manuscript revision on December 20, 2026.

**Implementation status:** The enhancements described in this document are present in the local development version of AI-PGAALS. The recorded functional verification was completed locally. Deployment and verification on the live server remain pending. Statements about implementation should retain this scope until deployment is confirmed.

**Use in the manuscript:** The numbered sections below describe implemented functions, formulas, workflows and limitations. Chapter numbers and table numbers may be adjusted to the approved manuscript outline. This document does not supply school approvals, student survey findings, curriculum endorsements or measured learning gains.

## 1. Overview of the Three Changes

AI-PGAALS was enhanced in three stages to address registration accuracy, the integrity of gamification and rankings, application security, and additional learning support. The First Change introduced school-roster registration, controlled retake rewards, a common assessment basis for rankings, and clearer progress evidence. The Second Change revised password recovery and introduced broader request throttling and authenticated communication with the Python machine-learning service. The Third Change added adaptive practice in Literacy and Numeracy, scheduled review, competency prerequisites, teacher diagnostics, reading measures, accessibility support and learner-identity protection.

The new learning-support functions operate alongside the existing proficiency-classification and activity-recommendation modules. They do not replace official assessment scoring with a machine-learning prediction or a Rasch ability estimate.

| Change | Main concern addressed | Implemented areas |
| --- | --- | --- |
| First Change | Account verification, repeat-attempt reward inflation, ranking comparability and progress visibility | School enrollment list; unique Student IDs; pending approval; cumulative coin entitlement; teacher-designated fixed assessments; percentage-based ranking; unseen-question preference; first/latest and follow-up comparisons |
| Second Change | Account-recovery usability, repeated write requests and unauthorized ML-service access | Revised Forgot Password interface; Back to login; centralized write throttling; separate login/recovery limits; service API key; separate administrator key; restricted diagnostic endpoints |
| Third Change | Additional adaptive practice, review scheduling, mastery guidance, teacher evidence and learner support | Provisional Rasch practice estimates; SM-2-style reviews; competency prerequisite graph; diagnostics; WCPM and miscue measures; narration; PDF worksheets; break reminders; ID-based labels; achievement points and badges; demonstration page |

## 2. First Change: Registration, Gamification Integrity and Progress Evidence

### 2.1 School-Roster Student Registration

Student registration was linked to a school enrollment list. A school-issued Student ID, full name and section must match an available enrollment record before a new student account is created. Full-name matching ignores letter case and collapses repeated spaces. This supports comparison with the school record while reducing avoidable mismatches caused by typing differences.

Student IDs are stored as text, trimmed and converted to uppercase. Leading zeroes are retained. Database uniqueness prevents the same Student ID from being assigned to multiple accounts. The enrollment record is claimed within a database transaction and locked during registration so that simultaneous requests cannot claim the same record independently.

Matching the roster does not automatically approve an account. A self-registered student remains pending until the authorized teacher or administrator reviews the request. This verification is based on the school records entered by authorized staff; it is not an external government identity check.

### 2.2 Enrollment Management and Existing Accounts

Approved teachers can manage enrollment entries for their own section, while administrators can manage the school enrollment list across sections. Staff can create an unused enrollment record or link an actual Student ID to an existing account that does not yet have one. Linking retains the account and its assessment history, which avoids requiring an existing student to register again.

New student accounts created through the teacher or administrator interface also require a Student ID. These workflows create or claim a corresponding enrollment entry. Authorized corrections to a linked account's name or section synchronize with the enrollment record. Registered enrollment entries cannot be removed through the unused-record removal function.

The Third Change later added encrypted name storage and public ID labels. Roster matching and staff approval from the First Change remain part of the final workflow; names continue to be used privately when school staff verify enrollment.

### 2.3 Controlled Coin Rewards for Assessment Retakes

Assessment rewards were changed to use cumulative entitlement for each student and assessment. A retake can increase the student's total reward only when the new result qualifies for a higher reward band. Repeating the same score or receiving a lower score does not create another full reward.

The existing project reward bands are:

| Official rounded assessment percentage | Total eligible coin entitlement |
| --- | ---: |
| 75% or below | 10 coins |
| Above 75% through 90% | 20 coins |
| Above 90% | 35 coins |

The adjustment is calculated as:

```text
New coins = max(0, eligible total entitlement - coins already issued
                for the same student and assessment)
```

For example, a first result of 40% produces 10 coins. Improving the same assessment to 80% produces 10 additional coins, bringing the total to 20. Improving it to 95% produces another 15 coins, bringing the total to 35. Repeating 95% produces no additional coins. These are gamification rules; they are separate from reading or Numeracy proficiency bands.

The student's record is locked during reward calculation, and the reward transaction is associated with the submission. Repeated requests cannot create an independent reward for the same submission. An authorized correction to a teacher-reviewed result can increase the recorded entitlement within the same cumulative ceiling. Spending wallet coins does not reset the amount already earned for an assessment. Historical rewards are retained rather than deducted retrospectively; pre-existing payments above the new entitlement are not rewritten or clawed back.

### 2.4 Teacher Confirmation of Oral Reading Results

Student-recorded word marks remain visible in the assessment history. However, oral-reading results must be reviewed by the teacher who owns the assessment before they are eligible for new assessment coin rewards or leaderboard inclusion. This separates an initial recorded result from a teacher-confirmed result used for those purposes.

Oral reading continues to use word-reading percentage when the task has no comprehension questions. The change does not add comprehension questions solely to obtain a reward or ranking score.

### 2.5 A Common Assessment Basis for Leaderboard Rankings

Teachers explicitly choose which fixed assessments are included in rankings. Assessments are initially excluded until the teacher designates them. Automatic question sets are excluded because students can receive different question selections and difficulty combinations.

For each designated assessment, the ranking uses the student's highest confirmed official percentage. All students within the selected ranking scope use the same number of designated assessments as the denominator. Missing or unscored results contribute zero, and a student needs at least one confirmed result to appear.

```text
Ranking score = sum of best confirmed percentages for designated assessments
                / number of designated assessments in the selected scope

Missing assessment contribution = 0
```

For example, if the designated assessments produce 80%, 60% and one missing result, the ranking score is `(80 + 60 + 0) / 3 = 46.67%`. Improving the first assessment to 90% changes the ranking to 50%. The earlier 80% is replaced by the higher result rather than added to it.

Rankings can be filtered by subject and section. The All Sections ranking uses designated assessments assigned to all sections. A section ranking can additionally include designated assessments assigned to that section. Wallet coins, XP, raw point totals and the number of attempts do not independently raise the ranking score. The average of completed assessments is displayed separately from the ranking score that includes missing work.

### 2.6 Unseen-Question Preference for Automatic Literacy Retakes

Automatic Literacy retakes prefer questions that do not appear in the student's previous submissions, within the required difficulty bands. This provides a mechanism for reducing immediate repetition while retaining the intended difficulty composition of the assessment.

The mechanism depends on the available question bank. Previously seen questions can be reused when a difficulty band does not contain enough unseen questions. Fixed assessments and fixed Numeracy worksheets retain their authored content. Therefore, a repeated assessment should not automatically be described as an independent measure of learning gain.

### 2.7 First/Latest Results and Teacher-Linked Follow-Ups

Learning-evidence tables were added to the Student Dashboard and the teacher's student profile. For the same assessment, these tables display the first score, latest score, attempt count and the difference between the scores. Oral reading is identified using WRP, while question-based assessments use their scored-answer percentages. The evidence also indicates whether the results are confirmed.

```text
Score difference in percentage points = latest percentage - first percentage
```

A change from 60% to 80% is a 20-percentage-point increase. This descriptive difference is distinct from a relative percentage increase, normalized gain or statistical test result.

Teachers can also link a follow-up assessment to an intervention or practice plan. The comparison uses the first submitted follow-up result after the link is established. It does not retrospectively choose the best follow-up score. A different Numeracy worksheet can be used when the teacher records a comparison basis explaining the relevant skills and difficulty. Matching the subject and assessment type is an eligibility check; it does not establish psychometric equivalence.

## 3. Second Change: Account Recovery and Service Security

### 3.1 Revised Forgot Password Interface

The Forgot Password page was revised to use the application's login-page styling. The revision includes a contained email form, readable validation and status messages, submission feedback and a Back to login control. The existing password-reset email and token workflow was retained.

The interface was checked in normal, validation-error and successful-submission states, across desktop and smaller viewports and in light and dark themes. These interface checks establish that the form and navigation can be rendered and used in the tested conditions. Actual delivery through the live mail provider still requires deployment-side verification.

### 3.2 Centralized Request Throttling

Centralized throttling was added for web write requests. The policy covers POST, PUT, PATCH and DELETE operations, while GET and HEAD reads do not consume the web-write allowance. Existing stricter route limits and the API's existing limiter remain applicable.

Authenticated users receive account-based budgets. Guest limits use the request IP address. Separate email-based budgets apply to login and password-recovery requests, so changing an IP address does not create a new allowance for the same normalized email within that route's account budget.

| Request category | Configured default budget |
| --- | --- |
| All web writes combined | 300 per minute per authenticated account, or guest IP |
| Ordinary write route | 60 per minute per route and actor |
| Assessment autosave route | 120 per minute per route and actor |
| Assessment submission route | 20 per minute per route and actor |
| Notification read updates | 120 per minute per route and actor |
| Administrator AI-model operations | 5 per minute per route and account |
| Login | 60 per minute per IP, plus 10 per minute per normalized email |
| Password recovery/reset | 10 per minute per IP, plus 3 per minute per normalized email |
| Password confirmation | 10 per minute per authenticated actor |

An actor is an authenticated account or a guest IP. These budgets are layered: a request must remain within every applicable allowance. The Third Change's local item-estimation operation also has a stricter route-specific limit of three requests per minute.

Requests exceeding an applicable budget receive HTTP 429 with retry information. Write requests that reach the limiter consume their allowance even when later form validation fails. Authentication or CSRF checks can reject a request before it reaches the limiter. Changing a record ID does not create a separate route allowance.

For a deployment with multiple application replicas, a shared limiter cache and correctly configured trusted proxies are needed to enforce the intended aggregate limits and guest-IP attribution. These are deployment configuration requirements.

### 3.3 Authenticated Communication with the Python ML Service

Laravel-to-Python requests now use a server-side service key through the `X-ML-API-Key` header. Administrative model evaluation and activation additionally require a separate `X-ML-Admin-Token` credential. The service key is supplied through the deployment environment rather than embedded in browser code or assessment data.

| Python endpoint | Access requirement |
| --- | --- |
| `GET /health` | Public minimal liveness response: status only |
| `GET /status` | Service API key |
| `POST /predict` | Service API key |
| `POST /admin/evaluate` | Service API key and separate administrator credential |
| `POST /admin/activate` | Service API key and separate administrator credential |

Authentication is checked before protected request processing. A missing or incorrect service credential is rejected. If the Python service's API credential is not configured, protected requests return a configuration-unavailable response rather than operating without authentication.

Interactive API documentation endpoints were disabled. Validation-error responses identify the relevant fields and messages without reflecting submitted input values. The public health endpoint reports liveness and does not demonstrate that a usable model is loaded; detailed model availability is checked through the authenticated status endpoint.

### 3.4 Assessment Saving When ML Is Unavailable

Official assessment results continue to use the application scoring workflow. Laravel skips prediction requests when its service key is missing, and administrator model operations report a configuration error when the required credentials are unavailable. Assessment results are not reclassified, retrained or relabeled merely because the security configuration changes.

This preserves the distinction between storing an assessment result and obtaining a supplementary ML prediction. The security changes add access controls around the service; they do not establish that every application dependency or deployment configuration is secure.

## 4. Third Change: Adaptive Practice and Learning Support

### 4.1 Adaptive Practice in Literacy and Numeracy

A separate Adaptive Practice module was added for both subjects. Teachers can create practice questions, answer choices, correct answers, optional passages, competency links and provisional item-difficulty settings. Eligible question-based content from completed assessments can also supply review items.

For a student, the module considers authorized items that are due for review and unlocked by the prerequisite rules. It estimates ability from recorded responses and selects an eligible item with difficulty nearest that estimate. Responses are graded on the server, recorded as practice evidence and used to update the review schedule.

This extends adaptation to Numeracy practice without replacing fixed Numeracy worksheets with a different assessment format. Existing official scoring, fixed assessment content and the existing ML/recommendation modules remain available. The usefulness and range of adaptation depend on the teacher providing an adequate bank of items across difficulty levels.

### 4.2 Provisional Rasch Ability and Item-Difficulty Estimates

The practice module implements a deterministic dichotomous one-parameter logistic Rasch calculation:

```text
P(correct) = 1 / (1 + exp(-(theta - b)))

theta = learner ability estimate
b = item difficulty
```

For equal ability and difficulty, the calculated correct-response probability is 0.5. This is a model probability, not the student's official assessment percentage.

The learner estimate uses a maximum-a-posteriori calculation with a zero-centered normal prior with standard deviation 2. Updates are bounded, and the estimate is constrained to the interval from -4 to 4. The calculation uses the latest recorded response to each distinct item, rather than treating repeated answers to the same item as independent additional items.

Ability estimates and item parameters are maintained separately for each teacher and subject. They should not be interpreted as one school-wide scale that directly compares Literacy with Numeracy.

New teacher-authored practice items begin with provisional difficulty settings of -1 for Easy, 0 for Middle and 1 for Difficult. Imported questions use their saved author bands, with an additional Enrichment setting of 2 where present. These are initial author settings, not empirically validated item calibrations.

Teachers can request local item estimation from actual recorded practice responses. The implemented guardrails require at least 20 learners, five connected items, ten different learners per item, and both correct and incorrect outcomes for each eligible item. Connectivity means that shared learner responses link the item bank rather than leaving separate, unlinked groups. The local procedure alternates regularized learner and item updates and centers item difficulties at zero. Insufficient evidence leaves item parameters unchanged.

The minimum counts are project guardrails. They do not establish adequate item fit, unidimensionality, local independence, fairness, reliability or external diagnostic validity. Practice responses can reflect learning and familiarity, so these local estimates should remain described as provisional until suitable psychometric validation is completed.

### 4.3 Scheduled Review through an SM-2-Style Procedure

A spaced-review schedule was added for each student and practice item. The implementation maps a correct response to quality 4 and an incorrect response to quality 1. This is the project's correctness-based adaptation of SM-2; pupils do not supply the quality grade themselves.

```text
First successful review: next interval = 1 day
Second consecutive successful review: next interval = 6 days
Later successful reviews: next interval = ceil(previous interval * EF)
Incorrect response: next interval = 1 day; repetition count resets

New EF = max(1.3, EF + 0.1 - (5-q)*(0.08 + (5-q)*0.02))
```

EF is the item's easiness factor, initially 2.5, and q is the mapped response quality. The server records the next due date, repetitions, interval and easiness. Submission identifiers, record versions and database locks protect review updates from duplicate requests. Items scheduled for a future date cannot be advanced through another normal review submission before they are due.

The schedule is a retention-support mechanism. Its implementation alone does not establish a measured improvement in retention or school performance.

### 4.4 Competency Prerequisites and Mastery Checks

Teachers can define competency codes, titles, subjects, source references and prerequisite relationships. These relationships form a directed graph. Validation rejects self-dependencies, cycles, cross-subject prerequisites and prerequisites belonging to another teacher.

A teacher can link an assessment or practice item to a competency. For mapped advanced work, student starts are checked against the prerequisite competencies. The implemented threshold requires at least 80% with evidence covering at least five distinct practice items, or a confirmed mapped assessment containing at least five questions.

For practice, the check uses the latest response to each of the five most recent distinct items for that competency. Assessment evidence uses the latest mapped assessment submission when its result is confirmed. When both usable sources exist, the more recent source governs the current check. A practice score of four correct answers out of five meets 80%; fewer than five distinct reviewed items does not meet the minimum evidence requirement. Assessment percentages are checked before display rounding, so a result below 80% is not promoted solely because it displays as 80%.

The gate applies to student starts of mapped work. Teacher-assisted assessment remains available to establish a baseline. Existing unmapped assessments have no new prerequisite restriction. Teachers must enter actual curriculum references and appropriate mappings; the graph does not certify MATATAG alignment or validate the threshold as a universal educational standard.

### 4.5 Teacher Learning Diagnostics

The teacher Learning Diagnostics page displays competency evidence for approved students in the teacher's section. The summary includes the number of learners with evidence, the number meeting the configured mastery rule and the average available score. Missing scores remain labeled as unavailable evidence.

The page also summarizes the latest oral-reading result per learner and teacher-owned assessment when the result has been confirmed by the assessment's teacher. Available measures include word counts, confirmed miscues, miscue percentage, WCPM and word-reading level. The class miscue percentage is weighted by the total recorded words:

```text
Class miscue percentage = total confirmed miscues / total recorded words * 100
```

Saved practice traces show the response outcome, ability estimate before and after the response, item difficulty, difficulty source and next review date. These records make the implemented adaptation reviewable. The diagnostics describe recorded evidence; they do not infer specific miscue types from a total count or independently diagnose a learning disability.

### 4.6 Additional Reading Measures and Tagged Comprehension

The existing WRP and comprehension calculations were retained. Miscue percentage and words correct per minute were added when the required error counts and reading time are available. Teachers can also tag Literacy questions as Literal or Inferential to obtain a separate answer-based breakdown.

Let W be the number of words, E the recorded errors, T the reading time in seconds, C the number of correct answers and Q the number of questions.

| Measure | Implemented formula |
| --- | --- |
| Word-reading percentage | `(W - E) / W * 100` |
| Miscue percentage | `E / W * 100` |
| Reading rate | `W / T * 60` words per minute |
| Words correct per minute | `(W - E) / T * 60` WCPM |
| Comprehension percentage | `C / Q * 100` |
| Literal comprehension percentage | `correct Literal-tagged answers / Literal-tagged questions * 100` |
| Inferential comprehension percentage | `correct Inferential-tagged answers / Inferential-tagged questions * 100` |

For illustration, 100 words, 10 errors and 120 seconds produce WRP of 90%, a miscue percentage of 10%, a reading rate of 50 WPM and 45 WCPM. This is a numerical example, not a reported student result.

An unrecorded reading time does not produce an estimated WCPM. Untagged questions are not assigned Literal or Inferential scores automatically. Saved question snapshots preserve the tags used for an attempt. WCPM is an additional descriptive measure and does not introduce a new reading-level cutoff. Oral tasks without comprehension questions continue to use their word-reading result.

### 4.7 Practice-Passage Voice Narration

Listen and Stop controls were added to practice passages. The browser uses an installed local voice when available. If the required browser feature or an installed voice is unavailable, the interface displays a fallback message rather than sending the passage to an external speech service.

The controls support listening during practice. They do not narrate the graded reading assessment and thereby change the conditions under which that reading result is obtained. Availability and pronunciation depend on the device's installed voice support.

### 4.8 Downloadable Worksheets for Offline Use

Authorized students and assessment-owning teachers can download blank worksheet PDFs. The download retains the original worksheet pages and source credits and includes offline-use instructions. It is available from worksheet results and the teacher learning page.

Students can print or answer the worksheet on paper and return it to their teacher. The feature does not provide offline account access, automatic marking of paper answers or background synchronization of offline scores. Download authorization is checked on the server, including section or prior-completion eligibility and applicable prerequisite checks.

### 4.9 Eye-Break Reminders

A nonblocking reminder appears after approximately 20 active minutes. Its counter is retained across navigation for the same account and browser. Hidden, unfocused and idle tabs do not continue accumulating active time. A return after at least 30 minutes away starts a fresh counter.

Students can indicate that they took a break or request another reminder in five minutes. The reminder does not force a logout, discard answers or submit an assessment. It is a session-support feature, not a clinical eye-health intervention or a fully enforced screen-time limit.

### 4.10 Child-Friendly Controls and Interface Adjustments

The new practice interface uses large answer targets, clear selected-answer states, visible keyboard focus and readable contrast. New practice controls and the targeted student navigation controls have a minimum height of 48 pixels. Milestone animations respect reduced-motion preferences.

The teacher practice layout was also adjusted to remove an unintended blank region above the page content. Browser checks confirm that the new teacher-page heading is reachable beneath the navigation at the tested sizes. These checks cover the new interfaces; they do not constitute a complete accessibility certification of every existing game or page.

### 4.11 ID-Based Public Labels and Protected School Names

Public student account labels were changed to use a school Student ID or a legacy learner code. Existing student names were moved into an encrypted identity crosswalk, and school roster names were encrypted. Authorized school staff can continue to use the private enrollment interface when names are needed for school verification.

The migration retains student account IDs and assessment results. Legacy learner codes are public labels and should not be described as newly issued school IDs. The encryption key must be retained so authorized records can be recovered. The implemented rollback restores names before removing the identity crosswalk.

This arrangement is pseudonymization rather than full anonymization. The login workflow still uses email addresses. Historical notifications, profile-change requests, previous exports and backups require their own privacy and retention review. The code change does not establish legal compliance, replace parental consent or supply an ethics approval.

### 4.12 Achievement Points, Streaks and Milestone Badges

A separate achievement-point system was introduced in Adaptive Practice. Eligibility requires a confirmed question-based assessment score of at least 80% on five or more questions, or teacher-confirmed Independent oral word reading. The latter uses the existing Independent word-reading band of at least 97% WRP.

Each different eligible assessment can generate one achievement award. Retaking the same assessment does not generate another award for it. Consecutive dates with eligible assessment awards determine the streak multiplier; repeated logins or clicks are not treated as successful-assessment days.

```text
Multiplier = min(2, 1 + 0.1 * (consecutive eligible days - 1))
Achievement points = round(10 * multiplier)
```

The first qualifying day corresponds to 10 points, the second to 11 points and the eleventh to the capped 20 points. These examples describe the rule and are not student research results. A current streak can expire after a break, while a badge already earned from a qualifying historical streak remains unlocked.

| Badge | Implemented eligibility rule |
| --- | --- |
| First successful assessment | At least one different eligible assessment |
| Steady learner | At least three consecutive dates with eligible assessment awards |
| Practice explorer | At least five distinct reviewed practice items |
| Mastery builder | At least five different eligible assessments |

Achievement points are separate from wallet coins, XP, assessment grades and leaderboard scores. Badge labels identify software milestones; they do not independently establish educational mastery beyond their stated eligibility rules.

### 4.13 Teacher-Only Demonstration

A teacher-only demonstration page allows simulated correct and incorrect responses to show changes in the Rasch estimate and next item difficulty. Separate remembered and forgotten examples show the review intervals. The page clearly identifies its examples as synthetic and does not write student grades, rewards, calibration evidence or real practice results.

## 5. Relationship between the Scoring and Learning Components

| Component | Responsibility | Interpretation in the manuscript |
| --- | --- | --- |
| Official assessment scoring | Computes WRP or scored-answer percentages from the assessment record | Recorded assessment result |
| Existing ML proficiency classification | Provides the configured supplementary proficiency prediction | Prediction, separate from the official score |
| Existing activity recommendation | Ranks eligible activities through the configured recommendation method, including Hybrid | Activity-selection support |
| Existing automatic Literacy question selection | Uses implemented performance and difficulty-band rules | Existing adaptive question workflow |
| New Rasch practice component | Estimates ability and selects an eligible due practice item near that estimate | Provisional practice adaptation within a teacher/subject pool |
| New spaced-review component | Determines when a reviewed item returns | Deterministic review scheduling |
| New competency graph | Checks mapped prerequisite evidence against the configured rule | Teacher-configured mastery gate |
| Coins, achievements and leaderboard | Apply their separate entitlement, milestone and ranking rules | Gamification measures with different purposes |

The manuscript should identify which component performs each operation. In particular, the presence of Decision Tree classification should not be used to claim that every next question is selected by the Decision Tree. Similarly, an achievement badge, a prediction confidence value and a ranking score should not be substituted for an official assessment result.

## 6. Recorded Functional Verification

The following results are recorded local development checkpoints. They refer to different versions of a growing test suite and must not be added together as independent totals.

| Checkpoint | Recorded automated verification | Recorded interface verification |
| --- | --- | --- |
| First Change | 471 Laravel tests; 13,573 assertions | Registration, enrollment, ranking and progress pages checked at 375px and 1366px |
| Second Change | 483 Laravel tests; 13,691 assertions; 18 Python tests | 24 recovery-page cases covering normal/error/success states, light/dark themes and four viewport sizes |
| Third Change | 500 Laravel tests; 13,802 assertions | 18 cases covering Student Practice, Teacher Diagnostics and the demonstration at three widths and in two themes |

The Third Change's recorded browser widths were 375, 768 and 1366 pixels. Checks included page overflow, new control sizes, the teacher-page heading, reminder behavior across navigation, local-voice narration and fallback, and interactive demonstration behavior. Asset building, Blade compilation, route caching and whitespace checks also passed. The local migration was applied and the existing identity mapping and assessment-submission count were checked for preservation.

These are functional verification results. They are separate from model accuracy, Macro F1, recommendation ranking metrics, user-acceptance ratings, psychometric validation and educational-effectiveness findings. The manuscript should report each evidence type under its corresponding method and results. The recorded tests do not establish that every possible input, device or live-server configuration is defect-free.

The initial December 19 locked-dependency audit reported 166 advisory entries across 20 packages, and the initial December 20 production-only audit reported 160 entries across 18 packages. The earlier total of 70 was a counting error and has been corrected. During subsequent deployment preparation, affected dependencies were updated; final full and production-only Composer audits, npm audit and the pinned Python runtime audit reported zero known vulnerabilities. These are dated dependency findings, not a certification that the whole system or server is free of vulnerabilities.

### Deployment Preparation Verification

Subsequent preparation updated the application to Laravel 13 with PHP 8.3 as its minimum, rebuilt the frontend and pinned the Python service dependencies while retaining the existing scikit-learn model-library version. The completed local regression run passed **512 Laravel tests with 13,843 assertions**, **19 Python tests**, **18 learning-interface browser cases** and **24 password-recovery browser cases**. These replace earlier checkpoints as the latest local software-verification evidence; checkpoint totals must not be added together.

The release configuration now checks production settings and authenticated ML connectivity, enters maintenance, creates a private database backup and applies migrations before the new web and queue services start. It retains the existing application key and persistent records. Backup or migration failures keep maintenance enabled. Automated checks cover these failure cases and preservation of encrypted records when an incorrect key is supplied.

Compose configuration validation passed locally. Actual Docker image execution, real SMTP inbox delivery, matching live credentials and live-server workflows still require CI and staging verification. No deployment or merge was performed. These adjustments support the same First, Second and Third Change release; they are not an additional research intervention or evidence of educational effectiveness.

## 7. Database Additions and Their Purposes

| Addition | Purpose |
| --- | --- |
| `users.student_number` | Stores the unique school-issued Student ID as text |
| `student_enrollments` | Stores school enrollment entries and their account linkage |
| `assessments.leaderboard_enabled` | Records the teacher's explicit inclusion decision |
| `student_identities` | Stores the encrypted student-name crosswalk |
| `student_enrollments.protected_name` | Holds the encrypted roster name |
| `learning_competencies` | Stores teacher-owned competency nodes and prerequisite references |
| `assessments.competency_id` | Links an assessment to its configured competency |
| `learning_items` | Stores practice content, ownership, competency link, difficulty and difficulty source |
| `learning_reviews` | Stores each student's item-review state and due date |
| `learning_review_attempts` | Records server-graded responses, ability traces and scheduled intervals |
| `learning_rewards` | Records achievement awards separately from spending coins |
| `learning_calibrations` | Records the evidence counts, subject and status of local item-estimation runs |

The existing assessment-submission records remain the source of assessment results. The added practice and achievement records support their own workflows rather than replacing those results.

## 8. Suggested Placement in the Manuscript

| Manuscript area | Material to incorporate |
| --- | --- |
| Chapter III: System design and methodology | Registration verification; permissions; service authentication; throttling; scoring formulas; the separate roles of ML, recommendations, Rasch practice, review scheduling and mastery checks; database changes |
| Chapter IV: Implementation and functional results | Implemented screens and workflows; the reward/ranking examples; actual saved practice traces; recorded test results; screenshots from the final deployed version when available |
| Chapter V: Conclusions and recommendations | State implemented capabilities and their observed functional scope; retain formal curriculum validation, psychometric evaluation and educational-effectiveness assessment as outstanding work where evidence is unavailable |
| User guide and appendices | School enrollment workflow; private handling of names; teacher ranking selection; competency and practice-bank setup; PDF use; narration/device requirements; break reminders; source-code evidence and test records |

Descriptions should follow the final system behavior rather than describing the three stages as three different deployed applications. The stage names can be retained in a revision or compliance table when the panel needs to trace its suggestions to the resulting implementation.

## 9. Research and Governance Requirements That Remain Separate

The following requirements cannot be supplied by implementing software features:

- Signed content validation, appropriate MATATAG/Phil-IRI mapping and actual endorsements from the relevant school or DepEd personnel.
- Actual parental consent and approved ethics/privacy procedures, including the proposed Appendix G materials.
- Collected paired pre-test and post-test data, the planned Grade 6 class-section coverage, justified gain calculations, appropriate paired analysis and reported effect sizes where supported by the research design.
- Actual teacher/student evaluation responses and the corresponding verified summary statistics.
- Psychometric validation of Rasch item/learner estimates, including assumptions, fit, reliability and appropriate external evidence before claiming a calibrated diagnostic system.
- Verification of the academic year and the university's official college/faculty name on the title page.
- Identification and replacement of any incorrect presentation file. No unrelated slide deck was deleted by these system changes.
- Final live-server checks and screenshots after deployment, followed by revision of statements that currently describe local implementation only.

When evidence for an item is unavailable, the manuscript should identify it as pending or recommended future work. Illustrative arithmetic, synthetic demonstration data and software-test fixtures must not be presented as collected pupil research data.

## 10. Implementation Evidence for Review and Appendices

The following project records support this description. They are implementation evidence rather than substitutes for academic literature or school research records.

| Change | Main project evidence |
| --- | --- |
| First Change | [Registration and leaderboard guide](adviser-registration-leaderboard-guide.md); [roster registration](../app/Support/StudentEnrollmentRegistration.php); [coin entitlement](../app/Support/AssessmentCoinRewards.php); [leaderboard calculation](../app/Support/StudentLeaderboard.php); [learning evidence](../app/Support/LearningEvidence.php) |
| Second Change | [Security checklist](panel-compliance-security-checklist.md); [request-limit rules](../app/Support/WriteRequestLimits.php); [request-limit settings](../config/request_limits.php); [Python API](../ai_pgaals_ml/api/main.py) |
| Third Change | [Third Change guide](third-change-system-suggestions.md); [practice workflow](../app/Support/LearningPractice.php); [Rasch calculation](../app/Support/RaschMeasurement.php); [review scheduling](../app/Support/SpacedRepetition.php); [mastery graph](../app/Support/CurriculumMastery.php); [achievement rules](../app/Support/LearningRewards.php); [identity handling](../app/Support/StudentPrivacy.php) |

Local verification records include `storage/logs/third-full-tests.log` and `storage/app/third-ui-results.json`. Select representative, readable evidence for the manuscript and remove credentials and personal learner information from screenshots or appendices.
