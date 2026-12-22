# AI-PGAALS: Review of Supplied Server Database Exports

Prepared on 21 December 2026. This report examines CSV files supplied by the project owner as server exports. The server origin, export procedure, current running release and timestamp timezone were not independently verified. No live server was contacted, no records were imported or changed, and no model was retrained.

## 1. Data scope and handling

Thirteen selected exports were opened. Sixteen other exports, including users, password-reset tokens, access tokens, sessions, push subscriptions, notifications and tutor conversations, were left unopened. The shared report excludes names, email addresses, original user/assessment/submission identifiers, attempt keys, answer text, passages and credentials. C01-C05 and R01-R06 are report-only case labels; their lookup file stays in ignored local storage and is not included in the shared package. Apply the school's research approval and access rules before circulating learner-derived examples.

| Evidence | Count | Meaning |
| --- | --- | --- |
| Assessments | 26 | 15 Literacy; 11 Numeracy |
| Submission rows | 155 | 99 Literacy; 56 Numeracy; repeat attempts are included |
| Distinct user IDs with a submission | 31 | Not a verified count of research participants or pupils; account roles were not inspected |
| ML prediction rows | 104 | 98 Literacy; 6 Numeracy |
| Progress rows | 195 | 155 linked to a result; 40 not yet linked |
| Worksheet attempts | 56 | 56 scored/reviewed worksheets |
| Assessment-linked coin transactions | 155 | 155; other transaction types excluded from reward checks |
| Migration records | 42 | Three current local migration names absent from export |

Submission timestamps range from 2026-11-05 03:49:37 to 2026-12-21 02:06:46 as exported. These timestamps do not establish the export's collection time or timezone. Individual table exports are not proof of a transactionally consistent database snapshot, although the checked links were consistent.

## 2. Rule-based classification and saved ML predictions

Official classifications were recalculated from exported numeric counts with the current project's actual PHP classes: PhilIri, AssessmentScores and NumeracyProficiency. The PHP helper loaded Composer classes without bootstrapping Laravel or configuring a database connection. Saved Literacy classifications matched this recalculation in all 99 Literacy submissions. The comparison below describes historical stored labels; it is not a held-out model accuracy, a newly evaluated model, or verified current prediction freshness.

| Subject | Results | With ML | Without ML | Agree | Differ |
| --- | --- | --- | --- | --- | --- |
| literacy | 99 | 98 | 1 | 94 | 4 |
| numeracy | 56 | 6 | 50 | 5 | 1 |

| Subject | Formula-based classification | Submission rows |
| --- | --- | --- |
| literacy | Independent | 33 |
| literacy | Instructional | 22 |
| literacy | Frustration | 44 |
| numeracy | Beginning | 38 |
| numeracy | Developing | 12 |
| numeracy | Proficient | 6 |
| numeracy | Advanced | 0 |

The classification totals count submission rows, including repeat attempts. They are not unique-pupil proficiency counts, pre/post changes or measured learning gains. Oral levels remain provisional until the owner-teacher confirmation required by the current code is recorded.

There were 99 matching labels and five differing labels among 104 comparable stored predictions. No source_revision, recorded_at or invalidation fields were present, so this audit cannot verify which prediction was generated for which score revision. If multiple predictions existed for a result, the analysis would select latest updated_at, then highest prediction ID; the supplied data has one saved prediction per compared result. Do not present the descriptive 99/104 agreement as model test accuracy.

| Case | Subject/type | Formula score | Official level | Saved ML label | Confirmation |
| --- | --- | --- | --- | --- | --- |
| C01 | Oral Reading | 67.65% | Frustration | Instructional | Oral review not recorded |
| C02 | Oral Reading | 89.42% | Frustration | Independent | Oral review not recorded |
| C03 | Numeracy | 77.14% | Proficient | Developing | Scored worksheet |
| C04 | Oral Reading | 81.73% | Frustration | Independent | Oral review not recorded |
| C05 | Oral Reading | 78.85% | Frustration | Instructional | Oral review not recorded |

C01 and C02 use the historical reading_level_random_forest_v1 model. C04 and C05 use the saved Literacy Decision Tree model; C03 uses the saved Numeracy Decision Tree model. These are mixed model versions, not one test cohort. The four oral cases are formula-derived word-reading results whose owner-teacher confirmation was not recorded. The export contains no teacher resolution log for these disagreements. No review decision has been invented or backfilled.

## 3. Scoring formulas and input compatibility

| Assessment | Formula and classification used by current code |
| --- | --- |
| Oral Reading | WRP = max(0, words - recorded errors) / words x 100. Independent: >=97%; Instructional: >=90% and <97%; Frustration: <90%. Teacher-confirmed miscues take precedence over red marks. Classification uses the pre-rounded percentage; the general score summary rounds the saved percentage to an integer. |
| Silent Reading | Comprehension = correct answers / question count x 100. Independent: >=80%; Instructional: >=59% and <80%; Frustration: <59%. |
| Numeracy | Score = integer-rounded(correct / question count x 100). Beginning: 0-59; Developing: 60-74; Proficient: 75-89; Advanced: 90-100. These are project-defined completed-assessment bands, not Phil-IRI levels. |

All 26 oral submissions have zero comprehension questions. Nevertheless, 25 of the 26 saved oral ML input snapshots contain a non-null comprehension_score. Six also use an integer-rounded reading_score where the current input preparation uses decimal WRP. The non-null comprehension values are incompatible with the agreed oral-only input design; the rounding differences identify an older input format and do not, by themselves, prove a later score edit. Keep these snapshots as historical evidence. After deploying the update, obtain owner-teacher confirmation where required and refresh predictions using current inputs; missing comprehension should remain null.

## 4. Result, progress and reward consistency

| Check | Exceptions found |
| --- | --- |
| CSV row shape and JSON parsing | 0 |
| Duplicate assessment result for the same attempt | 0 |
| Duplicate progress record for the same attempt | 0 |
| Duplicate assessment reward for the same result | 0 |
| Duplicate worksheet for the same progress record | 0 |
| Submission references an absent assessment | 0 |
| Invalid saved answer counts or points | 0 |
| Progress/result linkage mismatch | 0 |
| Prediction/result ownership or linkage mismatch | 0 |
| Reward/result ownership or linkage mismatch | 0 |
| Worksheet score/result mismatch | 0 |
| Saved Literacy label differs from current formula recalculation | 0 |
| Prediction confidence outside 0-1 | 0 |

Zero repeated result or reward rows were found for the same attempt/result in this export. This supports consistency of the saved records. It does not demonstrate what happens under network failure, simultaneous requests or a lost response; those require controlled before-and-after testing.

| Historical reward case | Distinct submissions | Reward rows | Recorded coins | Current maximum |
| --- | --- | --- | --- | --- |
| R01 | 3 | 3 | 105 | 35 |
| R02 | 3 | 3 | 105 | 35 |
| R03 | 2 | 2 | 70 | 35 |
| R04 | 2 | 2 | 45 | 35 |
| R05 | 2 | 2 | 70 | 35 |
| R06 | 2 | 2 | 40 | 35 |

Six user-assessment pairs have cumulative historical assessment rewards above the current maximum entitlement of 35 coins, with a maximum of 105. These payments are associated with separate submission rows and are not evidence of a duplicate request. All 26 oral submissions also have a positive historical reward without satisfying the current owner-teacher confirmation check. These records describe legacy policy/data, not proof that the new reward safeguards have failed. The current code preserves past wallet balances rather than clawing them back. Do not delete submissions or mass-reduce balances to make the historical report match the new policy; document the policy change and verify new test-account rewards after deployment.

## 5. Evidence available for interruption and retry

| Saved evidence | Observed | What can be stated |
| --- | --- | --- |
| Progress linked to a result | 155 | A saved attempt can be linked to its final result |
| Progress without a linked result | 40 | Open/unfinished records exist; the reason is not recorded |
| Positive reading elapsed time | 76 | Elapsed reading values were stored |
| Saved Literacy question deadlines | 4 | Some deadline fields are present |
| Saved Numeracy game-timer maps | 0 | The new Numeracy timer evidence is absent |
| Controlled live interruption tests in this audit | Not performed | No live recovery pass rate can be reported |

The CSVs contain final/current states rather than an ordered interruption event log. They cannot prove that an answer survived disconnection, that a deadline was unchanged across refresh, that a lost-response retry returned the same result, or that two simultaneous requests paid once. Forty unfinished records must not be counted as forty interruptions or failures. Use the deployment collection checklist for the required paired observations.

## 6. Latest saved Decision Tree evaluation reports

These metrics are copied from the latest successful evaluation record per subject, not recomputed by this audit. Cross-validation metrics refer to development/model-selection folds. Final-holdout metrics are a separate measurement and must be labeled separately. Failed/insufficient-data evaluation attempts are excluded when selecting the latest successful result.

| Latest saved evaluation | Literacy | Numeracy |
| --- | --- | --- |
| Evaluation ID | 39 | 38 |
| Completed timestamp as exported | 2026-11-23 00:55:25 | 2026-11-09 14:54:56 |
| Labeled rows / distinct learner IDs | 94 / 24 | 52 / 27 |
| Development / holdout rows | 71 / 23 | 38 / 14 |
| Learner-grouped CV folds | 5 | 5 |
| CV accuracy | 98.82% | 97.14% |
| CV macro precision | 98.89% | 92.22% |
| CV macro recall | 99.26% | 93.33% |
| CV macro F1 | 99.00% | 92.73% |
| CV F1 SD (percentage points) | 2.0 | 14.55 |
| Saved holdout accuracy | 100.00% | 100.00% |
| Distinct holdout learner IDs | 5 | 6 |

The latest Literacy evaluation is ID 39 (23 November), with 98.82% CV accuracy and 99.00% macro F1. The earlier screenshot's 97.4% / 97.5% belongs to evaluation ID 37 and should only be used when explicitly reporting that earlier run. The latest Numeracy evaluation is ID 38, with 97.14% CV accuracy and 92.73% macro F1. Its 14-row holdout contains 11 Beginning and three Developing records, zero Proficient and zero Advanced; its stored 100% holdout accuracy therefore provides no evidence for performance on the latter classes. Stored macro scores and per-class tables use different inclusion of absent labels in the current evaluator; state the averaging convention. High score-derived classification metrics do not establish measured learning improvement or independent diagnostic validity.

| Subject | Configured active model in export | Evaluation ID | CV accuracy | CV macro F1 |
| --- | --- | --- | --- | --- |
| literacy | literacy_decision_tree_20261108T085439Z | 32 | 96.36% | 96.44% |
| numeracy | numeracy_decision_tree_20261108T134303Z | 34 | 97.50% | 96.67% |

The active configuration rows point to older November 8 artifacts, sourced from evaluations 32 and 34. A later validated/recommended evaluation is not proof that its model was activated. This export also contains 87 historical Random Forest predictions and 17 Decision Tree predictions. Use one clearly identified evaluation run/version for each manuscript results table, and distinguish latest saved evaluation from configured active artifact and historical predictions. The running Python service's loaded artifact was not inspected.

## 7. Latest saved recommendation evaluations

| Approach | Precision@5 | Recall@5 | NDCG@5 | Coverage | Fallback | Latency |
| --- | --- | --- | --- | --- | --- | --- |
| content_based | 13.00% | 65.00% | 38.92% | 73.33% | 0.00% | 16.18 ms |
| collaborative | 14.00% | 70.00% | 46.73% | 73.33% | 5.00% | 15.39 ms |
| hybrid | 14.00% | 70.00% | 48.26% | 73.33% | 5.00% | 14.21 ms |

The latest successful recommendation records are IDs 34-36, dated 2026-11-10 13:10:38 as exported. Each records 125 interactions, 30 learner IDs, 15 eligible activities and 20 holdouts. The Hybrid record uses alpha 0.25 and records Precision@5 14.00%, Recall@5 70.00%, NDCG@5 48.26%, coverage 73.33%, fallback 5.00% and response time 14.21 ms. These differ from the earlier 10% / 50% / 32.1% screenshot. They are saved ranking-evaluation results, not newly executed measurements or classification accuracy. No recommendation activation row was supplied, so these evaluations do not establish the live selected recommendation mode. Precision@5 and Recall@5 describe the first five recommended items; @5 is the cutoff, not a percentage symbol.

## 8. Deployment and manuscript follow-up

| Finding | Required action |
| --- | --- |
| Three local migrations absent from supplied migration export | Verify the deployed release and run the project's backed-up release/migration procedure. Do not infer deployment completion from this CSV audit. |
| Historical oral ML inputs contain unassessed comprehension values | After deployment, verify oral features use decimal WRP and null comprehension, then refresh with the current model. Preserve the historical input snapshots. |
| Five historical prediction disagreements | Use the private case locator to find each teacher-owned result, inspect the original evidence, confirm/correct oral observations where needed, refresh ML, and record the teacher review reason. Keep the official formula-based result authoritative. |
| 51 results have no saved prediction; 50 are Numeracy | Check ML availability and feature/task support. Missing supplementary ML must not erase or alter an official result. Do not assume an error or invent the missing labels. |
| Historical rewards differ from current safeguards | Document the legacy policy. Test the new cap, teacher confirmation and duplicate prevention using dedicated test accounts; preserve real pupil records and balances. |
| No paired live recovery observations | Collect before/after attempt CSVs and screenshots for refresh, reconnection, timed items, lost response and simultaneous submit. Report actual outcomes, including failures. |
| Latest evaluations differ from screenshots and active versions | Choose and label the exact run/version used in each table; replace old screenshots or label them historical. Reevaluate changed inputs before claiming performance of an updated model. |

Migration names absent from the supplied export: 2026_12_14_000001_add_verified_enrollment_and_ranked_assessments; 2026_12_19_000001_add_learning_support; 2026_12_21_000001_add_classification_review_tracking. Their absence, together with absent new assessment/prediction columns, means the provided snapshot cannot demonstrate that the First/Third Change features or the new review-tracking migration are installed. Verify against the actual live instance before deploying; an export may be older than that instance.

## 9. Suggested manuscript wording

A read-only review of the supplied server database exports identified 155 assessment submissions, consisting of 99 Literacy and 56 Numeracy results. Among 104 stored ML predictions, 99 labels agreed with the classification recalculated from the implemented scoring formulas and five differed: four oral-reading cases and one Numeracy case. These comparisons describe historical stored outputs and do not constitute a new held-out model evaluation. The disagreements support retaining formula-based results as authoritative and requiring documented teacher review of conflicting supplementary predictions.

No duplicate result rows for the same user, assessment and attempt number, or duplicate assessment-reward rows for the same result, were found in the examined export. Six user-assessment pairs nevertheless contained historical cumulative coin payments above the current assessment entitlement ceiling. These observations describe saved records and legacy policy; they do not demonstrate interruption recovery or concurrent-request behavior. Controlled interruption-and-retry testing must therefore be reported separately using paired before-and-after records from dedicated test accounts.

Do not describe the supplied records as a verified research cohort, count unfinished progress as interruptions, report the five disagreements as reviewed, claim all models are current, or claim that the live update passed interruption tests. Those conclusions are not supported by these exports.
