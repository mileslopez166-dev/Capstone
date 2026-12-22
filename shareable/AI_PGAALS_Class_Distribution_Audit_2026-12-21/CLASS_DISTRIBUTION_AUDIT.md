# Class Distribution and Historical Evaluation Evidence Audit

The audit used the supplied server CSV exports and the available AI_PGAALS_Manuscript_Organized.docx. It addresses the historical versions cited in the manuscript, not later evaluation runs. Saved metadata and arithmetic were checked; the original row-level comparison datasets and split/fold rosters were not available for independent recounting. Original datasets and the source manuscript were not changed. No original-data retraining or historical fold reconstruction was performed.

## Evidence files and run identities

- Supplied ai_model_evaluations.csv: evaluations 37 (Literacy) and 38 (Numeracy). Contains dataset_info, comparison_metrics and recommended Decision Tree final_test_metrics.
- Supplied ai_model_versions.csv: three algorithm records for each named run. Dataset fingerprints, row/class totals, random seed and protocol agree across the three records within each run.
- ai_pgaals_ml/training/model_comparison.py: current comparison, grouped holdout, grouped cross-validation, preprocessing pipelines and metric calculation.
- app/Support/AlgorithmEvaluationService.php: builds subject-specific records from submissions and stores aggregate evaluation/provenance metadata. The reviewed code does not retain the exact input records or partition/fold rosters.
- docs/evaluation-reports/literacy-decision-tree-evaluation-report.md and the authentic Figure 60 image: both display the disputed 0.976 value.
- docs/evaluation-reports/numeracy-decision-tree-evaluation-report.md: historical Numeracy aggregate report.
- ai_pgaals_ml/preprocessing/*.py, processed CSVs, raw-file inventory, training/train_model.py and processed/model_evaluation_report.md: inspected to distinguish the legacy 44,497-row Random Forest baseline from the requested comparison runs.
- source-file-manifest.csv: SHA-256 digests for 53 inspected source/evidence files, including available datasets. No source data rows are redistributed.

| Subject | Version | Overall records | Reported unique learners | Development records | Held-out records | Held-out learners | Seed |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Literacy | 20261109T082917Z | 88 | 23 | 74 | 14 | 5 | 42 |
| Numeracy | 20261109T145443Z | 52 | 27 | 38 | 14 | 6 | 42 |

Literacy dataset fingerprint: 53e4da7728cb6a025676e303ed47ce4b71710361f8920cc55c8eb469bb9f523d.
Numeracy dataset fingerprint: b3da013b054b34db2faab104eff8e317e6e6bb332a533c69289da8eec68d161a.

## Class distributions

| Subject | Class | Overall records | Unique learners in class | Development records | Held-out records |
| --- | --- | --- | --- | --- | --- |
| literacy | Frustration | 35 | Not verified | 32 | 3 |
| literacy | Instructional | 21 | Not verified | 16 | 5 |
| literacy | Independent | 32 | Not verified | 26 | 6 |
| numeracy | Beginning | 36 | Not verified | 25 | 11 |
| numeracy | Developing | 10 | Not verified | 7 | 3 |
| numeracy | Proficient | 6 | Not verified | 6 | 0 |
| numeracy | Advanced | 0 | 0 | 0 | 0 |

The overall and learner totals agree with the manuscript's 88/23 and 52/27 reports. Overall class counts are checked against saved run metadata. Held-out counts are checked against saved Decision Tree support and confusion-matrix row totals. Development class counts are derived by subtraction, not by an independent recount of original assignments. Literacy: 32 + 16 + 26 = 74 development; 3 + 5 + 6 = 14 held-out; 74 + 14 = 88. Numeracy: 25 + 7 + 6 + 0 = 38 development; 11 + 3 + 0 + 0 = 14 held-out; 38 + 14 = 52.

Unique learners by class, development learner totals and historical learner intersections remain Not verified. Overall/held-out learner totals are saved metadata rather than a new row-level count. If one learner has records with multiple proficiency labels, class-wise learner counts can overlap; their sum need not equal the overall learner count.

Advanced has zero Numeracy records, hence zero corresponding learners. It was not evaluated. Proficient also has zero held-out records in the saved Numeracy result. A zero-support F1/precision/recall value is a reporting placeholder, not measured performance for an unrepresented class. Do not interpret the saved 100% Numeracy holdout accuracy as evidence about Proficient or Advanced.

## Shared splits, folds and preprocessing

| Question | Finding | Evidence strength |
| --- | --- | --- |
| Same dataset across Decision Tree, Random Forest and SVM? | All three saved algorithm records share the dataset fingerprint, counts, features and seed within each run. | Verified saved metadata; original input rows unavailable |
| Same holdout split? | Current code creates one GroupShuffleSplit before the candidate loop and passes the same development data to all candidates. | Code and common run provenance support shared design; original exact membership Not verified |
| Same CV folds? | Current code reuses a deterministic StratifiedGroupKFold with integer seed 42; all six saved records report five folds. | Current synthetic check produced identical fold lists; original fold membership Not verified |
| Learner overlap development/holdout? | Current code groups by learner and explicitly checks for an intersection. | Synthetic current-code check: zero overlap. Historical original-data overlap: Not verified |
| Learner overlap training/validation per fold? | Learner groups are supplied to GridSearchCV and cross_validate. | Synthetic current-code check: zero overlap. Historical folds: Not verified |
| Was five-fold stratified learner-grouped CV used? | Both saved runs report this protocol. Current source uses StratifiedGroupKFold, dynamically permitting up to five folds. | Saved protocol and source checked; original fold rosters/execution logs unavailable |
| Were preprocessing statistics fitted within folds? | Median imputation is in each candidate pipeline; SVM scaling is in its pipeline. CV fits cloned pipelines on training portions. | Verified current source/pipeline construction; no original execution trace |

Important distinctions: the holdout is learner-grouped GroupShuffleSplit, not a stratified record-level split; the 20% parameter refers to groups, so record proportions may differ. Numeric conversion, deduplication and choosing nonempty feature columns occur before splitting. The reported CV mean reuses folds used for hyperparameter tuning, so it is not nested CV. Deployment artifacts are refitted on the full input dataset, while final-holdout metrics use a separate development-only winner clone. Only the recommended Decision Tree has saved final-holdout metrics; no corresponding Random Forest/SVM holdout metric is asserted.

The original assignments were not found in the inspected local model directories, available reports/logs or supplied exports. A seed alone does not establish the historical input order, learner grouping, library versions or exact folds. No replacement original split was generated. Appendix J therefore lists fold distributions as Not verified with specific completion notes.

## Literacy Macro F1 discrepancy and Random Forest comparison

| Evidence | Value | Finding |
| --- | --- | --- |
| Evaluation 37: Decision Tree | 0.9748429348429348 | Saved mean cross-validation Macro F1 |
| Matching Decision Tree version record | 0.9748429348429348 | Agrees with evaluation record |
| Matching Random Forest version record | 0.9748429348429348 | Same recorded mean; tie verified for the saved metric |
| Table 10 | 97.5% | Correct one-decimal percentage rounding |
| Figure 60 image / historical Markdown report | 0.976 / 97.6% | Inconsistent with stored full-precision result; not explained by rounding |

0.9748429348429348 x 100 = 97.48429348429348%. This rounds to 97.5% to one percentage decimal or 0.975 to three fractional decimals. The current comparison code stores the mean of fold-level macro F1 scores. It does not derive that value by taking the harmonic mean of already-averaged precision and recall. The original origin/calculation of the image's 0.976 remains Not verified because report-generation/fold output was unavailable.

The saved Literacy Decision Tree and Random Forest records also agree on accuracy, macro precision, macro recall and F1 standard deviation; their selected hyperparameters differ. This supports a tie in the saved CV summary, not proof of identical predictions or equivalent performance outside the evaluated data. The manuscript's correct Table 10 value was retained. Only the Figure 60 discussion's 97.6% was changed to 97.5%, with yellow highlighting and an explanatory note. The authentic image remains unchanged.

## Legacy datasets and unresolved evidence

| Available processed file | Rows | Relationship to requested runs |
| --- | --- | --- |
| ai_pgaals_training_dataset.csv | 44497 | Separate preprocessing/baseline data; not a verified original comparison snapshot |
| clean_dataset.csv | 44497 | Separate preprocessing/baseline data; not a verified original comparison snapshot |
| crla_processed.csv | 6121 | Separate preprocessing/baseline data; not a verified original comparison snapshot |
| lana_processed.csv | 68282 | Separate preprocessing/baseline data; not a verified original comparison snapshot |
| nat_processed.csv | 6636 | Separate preprocessing/baseline data; not a verified original comparison snapshot |
| student_performance_processed.csv | 1044 | Separate preprocessing/baseline data; not a verified original comparison snapshot |

The legacy training code uses a stratified record-level train_test_split and a Random Forest, unlike the hosted subject-specific comparison. Its processed codes are not verified unique pupil identities and its 44,497 records must not be merged into or substituted for the manuscript's 88/52-record tables.

Required missing evidence: exact original input snapshots matching the recorded fingerprints; original development/holdout and per-fold membership; labels and group membership for private aggregation; original per-fold predictions/scores; historical code revision and Python/pandas/scikit-learn versions; and authentic Figure 60 report-generation output or a corrected same-run export. The manuscript contains yellow [TO BE COMPLETED: ...] notes for these items. No student names, IDs or group-code values were introduced into the additions or audit tables.

## Manuscript changes and preservation checks

- Used AI_PGAALS_Manuscript_Organized.docx as the available source; the source file remains unchanged.
- Added Tables 10A-10C immediately after Table 10 near Classification Algorithm Evaluation Results: overall class counts, class allocation counts and learner/overlap availability.
- Corrected the Figure 60 discussion to 97.5% and added the saved full-precision result, tie qualification and unresolved-image note.
- Added Appendix J with reported-fold availability, six algorithm/version metrics, provenance and completion notes.
- Highlighted every added visible run and the revised passage in yellow. Preserved all original tables, figures, styles, relationships and other package parts. Added a note to update contents/list-of-tables pagination in Word.
- Structural verification: 27 original tables preserved; 151 original media parts preserved; 166 original ZIP parts preserved byte-for-byte outside document.xml. Word page layout was not visually rendered, so repagination still needs review.
- No application, training or preprocessing code was modified. New audit helpers are in ignored local storage. No original-data models were fitted.
