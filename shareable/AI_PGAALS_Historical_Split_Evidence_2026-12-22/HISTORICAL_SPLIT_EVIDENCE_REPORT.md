# AI-PGAALS historical class and split evidence audit

Audit date: 22 December 2026 (Asia/Shanghai). No split generation, evaluation, model fitting or original-data modification was performed. Only aggregate findings are published.

## Evidence level

- **S — Saved:** a value in the original exported evaluation/model-version aggregate record, checked for internal consistency. Its independent original-row recount is **Not verified**.
- **C — Calculated:** arithmetic from saved totals or supports. Its independent original-assignment recount is **Not verified**.
- **R — Recounted:** independently counted from the original named-run input/split/fold assignments. **No historical R counts were available.**

This distinction applies even when a saved number matches the manuscript exactly. The report verifies what the saved records contain; it cannot certify unavailable row memberships.

## Original evidence and model versions

| Evidence | Source locator / scope |
| --- | --- |
| C:/Users/Miles/Downloads/pgaals/ai_model_evaluations.csv | Evaluation records id=37 (Literacy) and id=38 (Numeracy); dataset_info, final_test_metrics, comparison_metrics. |
| C:/Users/Miles/Downloads/pgaals/ai_model_versions.csv | Six records selected by subject and exact model version: Decision Tree, Random Forest and SVM for each named run; provenance.dataset, protocol, seed and training_date. |
| C:/Users/Miles/Downloads/pgaals/ml_predictions.csv | 104 application prediction rows; no predictions for either requested model version; no partition/fold fields. Only aggregate inventory inspected/exported. |
| ai_pgaals_ml/training/model_comparison.py | Original comparison implementation; source SHA-256 and pre-run Git revision recorded below. |
| app/Support/AlgorithmEvaluationService.php | Collects current completed submissions/features in memory and stores aggregate evaluation/model provenance. It does not persist a time-frozen input snapshot. |
| compose.yaml | Deployed ML_MODEL_ROOT=/models, backed by ml_models volume. Historical artifact paths are in metadata, but those versioned packages are absent locally. |

Original CSVs are not copied into the output package. historical-evidence-audit.json contains only selected aggregate model/evaluation metadata. source-file-checksums.csv records SHA-256 checksums for all 55 inspected original evidence files; all were unchanged after inspection.

## Stored dataset fingerprints

- Literacy — version `20261109T082917Z`, evaluation 37, dataset fingerprint `53e4da7728cb6a025676e303ed47ce4b71710361f8920cc55c8eb469bb9f523d`.
- Numeracy — version `20261109T145443Z`, evaluation 38, dataset fingerprint `b3da013b054b34db2faab104eff8e317e6e6bb332a533c69289da8eec68d161a`.

These fingerprints are stored values, identical across each run's three model records. They were not recomputed from original inputs because those snapshots were unavailable. The implementation hashes the ordered prepared DataFrame's learner-group column, label and selected features using pandas row hashes followed by SHA-256. This is different from a raw CSV file's SHA-256 checksum; a file checksum must not be substituted for the saved dataset fingerprint.

## Table 9a. Saved class distributions and Decision Tree partition counts

| Subject | Class | Overall records | Development (DT) | Held-out (DT) | Overall unique learners |
| --- | --- | --- | --- | --- | --- |
| Literacy | Frustration | 35 [S] | 32 [C] | 3 [S] | Not verified |
| Literacy | Instructional | 21 [S] | 16 [C] | 5 [S] | Not verified |
| Literacy | Independent | 32 [S] | 26 [C] | 6 [S] | Not verified |
| Literacy | Total | 88 [S] | 74 [S] | 14 [S] | 23 [S] |
| Numeracy | Beginning | 36 [S] | 25 [C] | 11 [S] | Not verified |
| Numeracy | Developing | 10 [S] | 7 [C] | 3 [S] | Not verified |
| Numeracy | Proficient | 6 [S] | 6 [C] | 0 [S] | Not verified |
| Numeracy | Advanced | 0 [C] | 0 [C] | 0 [C] | 0 (C: zero reported records) |
| Numeracy | Total | 52 [S] | 38 [S] | 14 [S] | 27 [S] |

All seven class triplets match the manuscript. Positive overall counts are S; Decision Tree held-out supports (including Proficient support 0) are S and match their confusion-matrix row sums; all per-class development counts are C = overall minus held-out. Numeracy Advanced 0 is C because that class is absent from the saved distribution and all rows/supports are already accounted for. Total development and held-out record counts are directly saved S values. Unique learners by nonzero class are Not verified; zero-record class learner counts are only logical C deductions from reported zero records.

The split class columns above apply to the recommended Decision Tree's saved support report. They are not independently verified RF/SVM class allocations. all-algorithm-count-availability.csv explicitly marks RF/SVM class-wise development/held-out counts Not verified. The original source intends one common split, but original equality cannot be established from metadata alone.

## Record and learner totals

| Subject | Overall records / learners | Development records / learners | Held-out records / learners | Independent historical recount |
| --- | --- | --- | --- | --- |
| Literacy | 88 [S] / 23 [S] | 74 [S] / Not verified | 14 [S] / 5 [S] (DT only) | Not verified |
| Numeracy | 52 [S] / 27 [S] | 38 [S] / Not verified | 14 [S] / 6 [S] (DT only) | Not verified |

Do not infer development learner counts of 18 or 21 by subtracting saved held-out counts: doing so assumes disjointness that cannot be independently checked. Nonzero per-class learner counts are unavailable in all partitions and algorithms. The stored overall learner counts apply to each algorithm's copied dataset provenance; the held-out learner counts occur only in the Decision Tree final-test report. See learner-partition-totals.csv for all six algorithm records.

## Table 9b. Five-fold training and validation class counts

The original assignments were not found. Every affected count is Not verified. Fold numbers 1–5 are labels based on the saved reported count, not reconstructed folds. The absence of fold evidence is shared by all three algorithms; this is not a claim that their historical memberships were identical. No count was guessed by dividing class totals by five.

### Literacy — all three algorithms

| Reported fold | Partition | Frustration | Instructional | Independent |
| --- | --- | --- | --- | --- |
| 1 | Training | Not verified | Not verified | Not verified |
| 1 | Validation | Not verified | Not verified | Not verified |
| 2 | Training | Not verified | Not verified | Not verified |
| 2 | Validation | Not verified | Not verified | Not verified |
| 3 | Training | Not verified | Not verified | Not verified |
| 3 | Validation | Not verified | Not verified | Not verified |
| 4 | Training | Not verified | Not verified | Not verified |
| 4 | Validation | Not verified | Not verified | Not verified |
| 5 | Training | Not verified | Not verified | Not verified |
| 5 | Validation | Not verified | Not verified | Not verified |

### Numeracy — all three algorithms

| Reported fold | Partition | Beginning | Developing | Proficient | Advanced |
| --- | --- | --- | --- | --- | --- |
| 1 | Training | Not verified | Not verified | Not verified | Not verified |
| 1 | Validation | Not verified | Not verified | Not verified | Not verified |
| 2 | Training | Not verified | Not verified | Not verified | Not verified |
| 2 | Validation | Not verified | Not verified | Not verified | Not verified |
| 3 | Training | Not verified | Not verified | Not verified | Not verified |
| 3 | Validation | Not verified | Not verified | Not verified | Not verified |
| 4 | Training | Not verified | Not verified | Not verified | Not verified |
| 4 | Validation | Not verified | Not verified | Not verified | Not verified |
| 5 | Training | Not verified | Not verified | Not verified | Not verified |
| 5 | Validation | Not verified | Not verified | Not verified | Not verified |

The complete algorithm-specific table is table-9b-all-algorithms-fold-counts.csv: 105 class/fold rows (3 algorithms x 5 folds x 7 subject-specific classes), with training records, validation records, class-wise learner counts and learner overlap all marked Not verified. Overall zero Advanced records imply no basis for claiming Advanced validation; they do not provide an archived fold roster.

## Table 9c. Shared dataset, split and learner-overlap verification

| Subject | Algorithm | Stored dataset metadata/fingerprint | Same original holdout membership | Same original CV fold membership | Dev/heldout learner overlap | Train/validation learner overlap |
| --- | --- | --- | --- | --- | --- | --- |
| Literacy | Decision Tree | Match [S] | Not verified | Not verified | Not verified | Not verified |
| Literacy | Random Forest | Match [S] | Not verified | Not verified | Not verified | Not verified |
| Literacy | SVM | Match [S] | Not verified | Not verified | Not verified | Not verified |
| Numeracy | Decision Tree | Match [S] | Not verified | Not verified | Not verified | Not verified |
| Numeracy | Random Forest | Match [S] | Not verified | Not verified | Not verified | Not verified |
| Numeracy | SVM | Match [S] | Not verified | Not verified | Not verified | Not verified |

Verified: all six records reference the correct evaluation, stored fingerprint, seed 42 and reported five folds; dataset metadata agrees across the three algorithms within each subject. Not verified: independently identical input rows, original shared held-out/fold membership, development/heldout learner intersections and each training/validation learner intersection. The seed is never used as proof of membership.

## Fold preprocessing and source provenance

| Question | Source finding | Historical-run verification |
| --- | --- | --- |
| Median imputation | SimpleImputer(strategy=median) is a Pipeline step in each estimator passed into GridSearchCV and cross_validate. | Actual original fold fit objects/statistics/logs: Not verified. |
| SVM scaling | StandardScaler follows imputation inside the SVM Pipeline. | Actual original fold fit objects/statistics/logs: Not verified. |
| Other preprocessing | Numeric coercion, duplicate removal and usable-column detection occur before splitting. | Do not claim every preprocessing operation was fitted separately within folds. |
| Holdout | GroupShuffleSplit(n_splits=1, test_size=.2, random_state=42), grouping by learner; explicit overlap assertion in source. | Original heldout indices/groups: Not verified. The 20% setting is group-based, not an exact row proportion. |
| Cross-validation | StratifiedGroupKFold(shuffle=True, random_state=42); groups passed to tuning and cross_validate. Code can reduce folds below five; these records report five. | Exact historical five fold rosters/class coverage: Not verified. |
| Across algorithms | One prepared frame and holdout split outside candidate loop; same seeded CV configuration is supplied to each candidate. | Membership identity at historical execution: Not verified. |
| Selection / final model | The reported CV estimate reuses tuning folds; it is not nested CV. The recommended winner's heldout metrics come from a development-only clone; deployment packages are refitted on all rows. | Do not use the full-data deployment package to recreate an independent heldout test. |

Current comparison source SHA-256: `b6db2ffb75d941d51d04ac8f57c2dd9bbd8d032d08f1e4d918380aceabe7967e`. It exactly matches the Git blob at pre-run commit `b2fd1fb21051ff69fc87ab31222345447e090962`. The inspected base checkout is `a5a92cfe029f9edb9ed1002162372e1bcc02fd80`, with existing uncommitted system changes preserved. Matching pre-run source corroborates the implementation; it does not bind the November server process to that code or prove executed fold statistics. The metadata lacks executed source-commit and historical dependency-version attestations.

## Evidence excluded from the historical counts

| Available file/evidence | Actual observation | Why it cannot establish the named runs |
| --- | --- | --- |
| ai_pgaals_ml/processed/clean_dataset.csv | 44,497 independently recounted legacy rows; same total in ai_pgaals_training_dataset.csv. | Separate reading_level_random_forest_v1 baseline, not the 88/52-record comparisons. |
| ai_pgaals_ml/processed/model_evaluation_report.md | Legacy model: 44,497 rows; 8,900 heldout rows. | Different model identity, scale and evaluation pipeline. Its heldout supports/folds are not transferred. |
| Other CRLA/NAT/LaNA/student-performance processed datasets and raw sources | Source/legacy inventories and byte hashes retained; no matching frozen 88/52-row input snapshot found. | Presence of source datasets does not establish the historical live-submission dataset or row order. |
| ml_predictions.csv | 87 reading_level_random_forest_v1; 11 older Literacy 20261108T085439Z; 6 older Numeracy 20261108T134303Z; 0 requested-version rows. | Application inference records are not original out-of-fold or heldout evaluation predictions. |
| Later assessment_submissions.csv / assessments.csv export | Byte hashes retained; not imported, recomputed or filtered into a replacement training set. | Later records/corrections and unavailable historical feature/input state cannot be silently treated as either frozen run. |
| Reports/screenshots/previous audit | Useful secondary summaries only. | Not substitutes for original row/split/fold rosters. |

No notebooks were found in the inspected project evidence directories. The 57 available application/QA logs contained no mention of either requested model version; no original run-linked split/fold log was identified. training-log-search.csv records their paths, byte sizes, checksums and zero target-version mention counts without publishing raw log content. No matching historical run archives or newer named manuscript were found by the connected Drive searches, and no Word session was connected. Search roots, candidate paths and archive inspections are recorded in historical-evidence-audit.json; these findings do not claim a search of every unavailable school/server backup.

## Missing evidence and expected locations

| Missing evidence | Expected location, if known | Effect |
| --- | --- | --- |
| Original prepared input snapshots for both named versions | Not persisted by inspected compare_models implementation; check separately archived requests, frozen assessment exports, notebooks or server backups, if any. | No independent overall/class learner recount or fingerprint recomputation. |
| Original development/heldout row and learner assignments | Not written by inspected implementation; only in-memory indices. No known original filename. | Exact memberships, RF/SVM per-class allocation and learner overlap Not verified. |
| Original training/validation membership for each of five folds | Not written by inspected implementation; check separately retained fold manifests/notebooks, if any. | All original per-fold class/learner counts and overlap Not verified. |
| Historical model packages | /models/{literacy / numeracy}/{named_version}/{decision_tree / random_forest / svm}.pkl in deployed ml_models Docker volume; paths saved in ai_model_versions.csv. | Packages absent locally. Inspect only in authorized server/backup access; packages alone do not restore missing rosters. |
| Comparison JSON | /models/comparisons/{literacy / numeracy}/latest.json in deployed ml_models volume; latest.json is overwritten by later runs. | May corroborate aggregate metadata if still the matching version; does not contain input rows/fold rosters in inspected source. |
| Original out-of-fold and heldout true/predicted row pairs | Not saved by inspected comparison function. ml_predictions.csv is older application inference history, not evaluation predictions. | No row-level audit of historical metrics or partition class support beyond stored DT aggregate report. |
| Historical source commit and environment/package lock for execution | Deployment build/release logs or image digest and historical Python/pandas/scikit-learn versions, if retained. | Pre-run source is corroborated, but actual historical execution and preprocessing fit statistics Not verified. |
| Any newer manuscript with existing Tables 9a-9c | No connected Word session or matching newer Drive file found. Latest relevant local copy is the 21 December highlighted manuscript. | New highlighted copy based on that available local file; no claim it includes unprovided later edits. |

The inspected compare_models writes versioned .pkl packages and an overwritable comparisons/{subject}/latest.json. It does not save input snapshots, row/fold assignments or per-row evaluation predictions. Such original evidence may never have been retained; do not promise that retrieving the model package alone will recover it. Keep any future new evaluation in a separately dated run and do not relabel its split as November evidence.

## Manuscript-ready methodology

The saved records for Literacy version 20261109T082917Z (evaluation 37) and Numeracy version 20261109T145443Z (evaluation 38) report random seed 42 and five-fold stratified learner-grouped cross-validation. The inspected implementation creates a learner-grouped holdout once before comparing candidates and passes learner groups to both GridSearchCV and cross_validate. The code uses GroupShuffleSplit(test_size=0.2), which targets a proportion of learner groups rather than guaranteeing exactly 20% of assessment records. Median imputation is contained within each candidate Pipeline, and SVM standard scaling is inside its Pipeline; in this implementation these transformations are fitted on each training fold. Numeric conversion, duplicate removal and selection of nonempty feature columns occur before splitting. The comparison source matches a repository revision preceding the runs, but the saved model metadata does not identify the actual executed source commit or dependency versions. Original input snapshots, split/fold rosters, fitted fold preprocessors and execution logs were unavailable; consequently historical membership equality, learner disjointness, per-fold class counts and actual historical fold-fit execution remain Not verified. A seed or matching dataset fingerprint does not establish the original assignments. No new split or model evaluation was run for this audit.

## Manuscript-ready results

The saved Literacy dataset metadata reports 88 records from 23 learners, including 35 Frustration, 21 Instructional and 32 Independent records. The recommended Decision Tree's held-out report stores supports of 3, 5 and 6, respectively. Subtracting those supports from the overall class totals gives development counts of 32, 16 and 26, totaling 74. The saved Numeracy metadata reports 52 records from 27 learners, including 36 Beginning, 10 Developing and 6 Proficient records. Its recommended Decision Tree held-out supports are 11 Beginning, 3 Developing and 0 Proficient; development counts calculated by subtraction are 25, 7 and 6, totaling 38. Advanced is omitted from the saved class distribution; its zero total is calculated because all 52 records are accounted for by the other three classes. These figures match Table 9a as saved aggregates and arithmetic, while an independent recount from original assignments remains Not verified.

All three algorithm-version records within each subject contain the same stored dataset metadata and fingerprint. This corroborates a common reported dataset but does not independently prove identical training rows, held-out membership or fold assignments. Decision Tree is the only algorithm with a saved final-holdout report in these exports; its class supports are not presented as independently verified Random Forest or SVM allocations. Overall learner totals (23 and 27) and Decision Tree held-out learner totals (5 and 6) are saved aggregates. Development learner totals and nonzero class-wise learner counts remain Not verified; the development totals were not filled by subtracting learner counts because historical disjointness is unverified. Class-wise unique-learner counts can overlap if one learner has records in more than one class.

No Advanced records are represented in the reported Numeracy dataset, so no Advanced performance is claimed. Proficient has six reported records overall but zero support in the Decision Tree held-out set; that held-out evaluation does not establish performance for Proficient. Original validation-fold class coverage is Not verified. A zero-support metric placeholder is not an observed class-performance result.

## Manuscript update scope

The available latest relevant local copy, AI_PGAALS_Manuscript_Verified_Class_Distributions_Yellow.docx (21 December), was used as the editable source. It contained Tables 10A–10C rather than the requested 9a–9c captions. The new copy replaces that earlier audit block with Tables 9a–9c and places it before the original Table 10. Table 9b has separate Literacy/Numeracy continuations. Related methodology claims are qualified and Appendix J is revised. All new/revised text and table text is highlighted yellow. Original figures and unrelated manuscript content are retained. If there is a later unprovided manuscript, merge the supplied highlighted changes into that version. Update Word's table/page fields after repagination; no page numbers are guessed.

## Reproduction and checks

Commands used: `python scripts/qa/audit_historical_split_evidence.py`, `python scripts/qa/write_historical_split_report.py`, read-only Git history/blob inspection and connected Drive discovery. The scripts read aggregate exports and static source; they never call train/evaluate/prepare/split functions. No scikit-learn model was fit. Original byte hashes, count/support arithmetic, per-algorithm metadata equality and original manuscript package preservation were checked. source-file-checksums.csv and manuscript-preservation.json contain the verification details.
