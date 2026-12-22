# Algorithm-specific historical class and split evidence

Source manuscript: AI_PGAALS_Manuscript_Figure60_and_Class_Distribution_Revised.docx. Audit/revision date: 22 December 2026. Original datasets were not changed; no new split or evaluation was created.

S = stored in an original aggregate evaluation/model-version record. C = calculated from stored totals/supports. Every independent historical row/split/fold recount remains Not verified because original assignments were unavailable.

## Original evidence found

- C:/Users/Miles/Downloads/pgaals/ai_model_evaluations.csv: records 37 (Literacy) and 38 (Numeracy).
- C:/Users/Miles/Downloads/pgaals/ai_model_versions.csv: all six matching Decision Tree, Random Forest and SVM records.
- ai_pgaals_ml/training/model_comparison.py and app/Support/AlgorithmEvaluationService.php: preparation, grouping, fit and aggregate storage implementation.
- Original legacy/source datasets and processed files, model reports, available logs and saved application predictions were inspected without creating a replacement split. Their inventory/hashes are included.
- Literacy: version 20261109T082917Z; saved dataset fingerprint `53e4da7728cb6a025676e303ed47ce4b71710361f8920cc55c8eb469bb9f523d`.
- Numeracy: version 20261109T145443Z; saved dataset fingerprint `b3da013b054b34db2faab104eff8e317e6e6bb332a533c69289da8eec68d161a`.

Each run's three model records have matching stored dataset metadata/fingerprints, seed 42 and five reported folds. These stored matches do not prove identical original row, test or fold assignments. Fingerprints were not independently recomputed because the original prepared snapshots were unavailable.

## Table 9a: algorithm-specific record and learner counts

### Literacy — Decision Tree

| Class | Overall records | Development records | Held-out test records | Overall unique learners |
| --- | --- | --- | --- | --- |
| Frustration | 35 [S] | 32 [C] | 3 [S] | Not verified |
| Instructional | 21 [S] | 16 [C] | 5 [S] | Not verified |
| Independent | 32 [S] | 26 [C] | 6 [S] | Not verified |
| Total | 88 [S] | 74 [S] | 14 [S] | 23 [S] |

### Literacy — Random Forest

| Class | Overall records | Development records | Held-out test records | Overall unique learners |
| --- | --- | --- | --- | --- |
| Frustration | 35 [S] | Not verified | Not verified | Not verified |
| Instructional | 21 [S] | Not verified | Not verified | Not verified |
| Independent | 32 [S] | Not verified | Not verified | Not verified |
| Total | 88 [S] | 74 [S] | 14 [S] | 23 [S] |

### Literacy — SVM

| Class | Overall records | Development records | Held-out test records | Overall unique learners |
| --- | --- | --- | --- | --- |
| Frustration | 35 [S] | Not verified | Not verified | Not verified |
| Instructional | 21 [S] | Not verified | Not verified | Not verified |
| Independent | 32 [S] | Not verified | Not verified | Not verified |
| Total | 88 [S] | 74 [S] | 14 [S] | 23 [S] |

### Numeracy — Decision Tree

| Class | Overall records | Development records | Held-out test records | Overall unique learners |
| --- | --- | --- | --- | --- |
| Beginning | 36 [S] | 25 [C] | 11 [S] | Not verified |
| Developing | 10 [S] | 7 [C] | 3 [S] | Not verified |
| Proficient | 6 [S] | 6 [C] | 0 [S] | Not verified |
| Advanced | 0 [C] | 0 [C] | 0 [C] | 0 [C] |
| Total | 52 [S] | 38 [S] | 14 [S] | 27 [S] |

### Numeracy — Random Forest

| Class | Overall records | Development records | Held-out test records | Overall unique learners |
| --- | --- | --- | --- | --- |
| Beginning | 36 [S] | Not verified | Not verified | Not verified |
| Developing | 10 [S] | Not verified | Not verified | Not verified |
| Proficient | 6 [S] | Not verified | Not verified | Not verified |
| Advanced | 0 [C] | Not verified | Not verified | 0 [C] |
| Total | 52 [S] | 38 [S] | 14 [S] | 27 [S] |

### Numeracy — SVM

| Class | Overall records | Development records | Held-out test records | Overall unique learners |
| --- | --- | --- | --- | --- |
| Beginning | 36 [S] | Not verified | Not verified | Not verified |
| Developing | 10 [S] | Not verified | Not verified | Not verified |
| Proficient | 6 [S] | Not verified | Not verified | Not verified |
| Advanced | 0 [C] | Not verified | Not verified | 0 [C] |
| Total | 52 [S] | 38 [S] | 14 [S] | 27 [S] |

Overall counts and total development/test rows for all three algorithms are copied from each original model record's stored dataset provenance. Only Decision Tree has saved test class support, and its development class allocations are calculated by subtraction. RF/SVM class allocations are Not verified and are not filled by copying Decision Tree values. The overall Advanced zero is calculated from complete saved class totals; no Advanced performance is claimed. Numeracy Proficient has zero saved Decision Tree held-out support, so the held-out result does not establish Proficient performance.

Class-specific nonzero unique-learner counts remain Not verified; zero Advanced learners is a logical deduction from zero reported records. Learners can contribute multiple records and span more than one class. Do not equate records with unique learners or add overlapping class-wise learner counts.

| Subject | Algorithm | Overall learners | Development learners | Test learners |
| --- | --- | --- | --- | --- |
| Literacy | Decision Tree | 23 [S] | Not verified | 5 [S] |
| Literacy | Random Forest | 23 [S] | Not verified | Not verified |
| Literacy | SVM | 23 [S] | Not verified | Not verified |
| Numeracy | Decision Tree | 27 [S] | Not verified | 6 [S] |
| Numeracy | Random Forest | 27 [S] | Not verified | Not verified |
| Numeracy | SVM | 27 [S] | Not verified | Not verified |

## Count reconciliation

Literacy DT: 35=32+3, 21=16+5, 32=26+6; overall 88=74+14. Numeracy DT: 36=25+11, 10=7+3, 6=6+0; overall 52=38+14. Advanced: 52-(36+10+6)=0. Stored test supports equal the corresponding confusion-matrix row sums. Original-assignment recounts remain Not verified. RF/SVM total row counts reconcile as stored metadata; their per-class partition sums and all fold sums cannot be checked without original assignments.

## Table 9b: algorithm-specific fold evidence

Fold numbers 1-5 are labels from the saved reported fold count. Training and validation rotate within development; they are not a fixed three-way training/validation/testing split. No fold count is estimated from totals.

### Literacy — Decision Tree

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

### Literacy — Random Forest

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

### Literacy — SVM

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

### Numeracy — Decision Tree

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

### Numeracy — Random Forest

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

### Numeracy — SVM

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

## Table 9c: shared-assignment and overlap findings

| Subject | Algorithm | Stored metadata | Same original test membership | Same original folds | Dev/test learner overlap | Train/validation learner overlap |
| --- | --- | --- | --- | --- | --- | --- |
| Literacy | Decision Tree | Match [S] | Not verified | Not verified | Not verified | Not verified |
| Literacy | Random Forest | Match [S] | Not verified | Not verified | Not verified | Not verified |
| Literacy | SVM | Match [S] | Not verified | Not verified | Not verified | Not verified |
| Numeracy | Decision Tree | Match [S] | Not verified | Not verified | Not verified | Not verified |
| Numeracy | Random Forest | Match [S] | Not verified | Not verified | Not verified | Not verified |
| Numeracy | SVM | Match [S] | Not verified | Not verified | Not verified | Not verified |

No identical historical splits/folds or zero learner overlaps are claimed. The inspected source intends one common grouped split and a seeded grouped CV configuration, but original assignments are missing. Imputation and SVM scaling are within the estimator Pipelines in the inspected source; actual original fold-fit execution remains Not verified.

## Missing evidence and expected locations

| Missing evidence | Expected location / limitation | Impact |
| --- | --- | --- |
| Original prepared input snapshots for both named versions | Not persisted by inspected compare_models implementation; check separately archived requests, frozen assessment exports, notebooks or server backups, if any. | No independent overall/class learner recount or fingerprint recomputation. |
| Original development/heldout row and learner assignments | Not written by inspected implementation; only in-memory indices. No known original filename. | Exact memberships, RF/SVM per-class allocation and learner overlap Not verified. |
| Original training/validation membership for each of five folds | Not written by inspected implementation; check separately retained fold manifests/notebooks, if any. | All original per-fold class/learner counts and overlap Not verified. |
| Historical model packages | /models/{literacy / numeracy}/{named_version}/{decision_tree / random_forest / svm}.pkl in deployed ml_models Docker volume; paths saved in ai_model_versions.csv. | Packages absent locally. Inspect only in authorized server/backup access; packages alone do not restore missing rosters. |
| Comparison JSON | /models/comparisons/{literacy / numeracy}/latest.json in deployed ml_models volume; latest.json is overwritten by later runs. | May corroborate aggregate metadata if still the matching version; does not contain input rows/fold rosters in inspected source. |
| Original out-of-fold and heldout true/predicted row pairs | Not saved by inspected comparison function. ml_predictions.csv is older application inference history, not evaluation predictions. | No row-level audit of historical metrics or partition class support beyond stored DT aggregate report. |
| Historical source commit and environment/package lock for execution | Deployment build/release logs or image digest and historical Python/pandas/scikit-learn versions, if retained. | Pre-run source is corroborated, but actual historical execution and preprocessing fit statistics Not verified. |

The versioned model packages are expected under /models/{subject}/{version}/{algorithm}.pkl in the deployed ml_models volume; comparisons/{subject}/latest.json is overwritten by subsequent runs. The inspected implementation does not save original input snapshots, split/fold memberships or evaluation row predictions. Model packages or a later export alone cannot recreate that missing original evidence. The separate 44,497-row baseline and older application prediction records are not used as the requested historical inputs.

## Manuscript revisions

- Used the exact named source manuscript, not an earlier copy.
- Table 9a now has six explicitly labeled subject/algorithm record tables and an algorithm-labeled learner-total continuation. Supported original numbers were retained; unsupported RF/SVM class partition counts are Not verified.
- Table 9b now has six explicitly labeled subject/algorithm five-fold tables; all 105 class/fold rows retain Not verified for unavailable training/validation counts.
- Table 9c was checked; its original algorithm-specific metadata/overlap findings were retained unchanged.
- Related classification prose now states that the original exports were directly inspected for this revision and distinguishes source preprocessing design from unverified historical execution.
- Missing-evidence notes use yellow [TO BE COMPLETED: ...] text. Every addition/revision is highlighted yellow. All original figures, Figure 60 discussion, Table 10 and unrelated package parts were preserved.

Preservation check: 122 original media files and 731 untouched original body nodes preserved; only word/document.xml changed in the Word package. Source and output hashes are in manuscript-preservation.json.

## Researcher follow-up

Obtain genuinely archived original prepared rows, holdout/fold membership and historical environment evidence from authorized server backups or original research files, if retained. Publish only aggregate counts. If original evidence cannot be recovered, keep Not verified. Any future replacement evaluation must be separately dated and labeled NEW RUN; it must not replace the historical assignments silently. Refresh Word's page/List of Tables fields after repagination; no page numbers were invented.
