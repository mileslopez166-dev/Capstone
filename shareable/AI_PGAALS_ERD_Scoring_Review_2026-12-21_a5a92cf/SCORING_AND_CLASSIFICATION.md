# Scoring, decimals and classification: current implementation

This is a description of commit a5a92cf. No application formulas were changed to create this handoff. The included CSV examples are synthetic arithmetic inputs evaluated by the current PHP classes; they are not pupil results or validation findings.

## 1. Assessment result storage

- `assessment_submissions` belongs to an `assessment` and a student in `users` and stores integer `correct_count`, `question_count`, `points`, `possible_points`, and `attempt_number`.
- `phil_iri` is JSON. It can store two-decimal `word_reading_percent` / `comprehension_percent`, component levels, the overall `level`, word/miscue counts, timing, marks and teacher-review information. These JSON properties do not appear as independent SQL columns in the ERD.
- General percentage reporting is computed by `AssessmentScores::percentage()` and returns `?int`; there is no single persisted decimal percentage column that controls every workflow.
- `ml_predictions.prediction` and `confidence_score` are separate supplementary model outputs. Confidence is stored as `DECIMAL(5,4)` on a 0–1 scale and cast to float. It is not a student's percentage or independently measured model accuracy.

## 2. Reading formulas and thresholds as coded

| Measure | Formula | Implemented bands |
| --- | --- | --- |
| Oral word-reading percentage (WRP) | max(0, total words − miscues) / total words × 100 | Independent: raw ≥97; Instructional: raw ≥90 and <97; Frustration: raw <90 |
| Silent/listening comprehension | correct answers / question count × 100 | Independent: raw ≥80; Instructional: raw ≥59 and <80; Frustration: raw <59 |
| Reading speed | total words / reading seconds × 60 | A separate rate, not the level threshold |
| Correct words per minute | max(0, words − miscues) / reading seconds × 60 | A separate oral-reading rate |
| Miscue percentage | miscues / total words × 100 | A separate error measure |

`PhilIri::calculate()` rounds saved/display percentages to two decimal places, but passes the unrounded computed value to the reading-level functions. Current oral activities do not require comprehension questions. When an oral record contains both usable WRP and comprehension, this function uses the lower component level; otherwise its level comes from WRP. Silent/listening level comes from comprehension. A 20-item Group Screening Test uses a 14-correct screening cutoff and does not establish an individual reading level.

Teacher-reviewed oral miscues take precedence when present; otherwise recorded red-mark counts can supply WRP. Missing measurements remain missing. `AssessmentScores::isConfirmed()` also requires the assessment creator's review for confirmed oral results. A displayed score alone does not imply teacher confirmation.

## 3. General reporting and Numeracy

`AssessmentScores::percentage()` returns a whole-number percentage using PHP `round()`: oral WRP is rounded from its two-decimal Phil-IRI value; scored-question results use `round(correct_count × 100 / question_count)`; a remaining comprehension-only fallback rounds its Phil-IRI value. Missing or unscored results can return null.

`NumeracyProficiency::forSubmission()` uses this integer percentage, then applies the project-defined bands:

| Integer percentage | Numeracy label |
| --- | --- |
| 0–59 | Beginning |
| 60–74 | Developing |
| 75–89 | Proficient |
| 90–100 | Advanced |

The Numeracy bands reproduce completed-assessment score ranges; they are not Phil-IRI reading levels. Out-of-range or missing integer values return null. `forPercentage()` accepts `?int`; callers should not pass arbitrary decimal values directly and assume decimal banding.

## 4. Decimal boundaries requiring attention during review

| Path | Synthetic raw percentage | Rounded value | Current classification |
| --- | --- | --- | --- |
| Comprehension | 58.50 | Whole-number report: 59 | Frustration, because the raw value is below 59 |
| Comprehension | 79.50 | Whole-number report: 80 | Instructional, because the raw value is below 80 |
| Comprehension | 79.995 | Two-decimal display: 80.00 | Instructional, because the raw value is below 80 |
| Oral WRP | 89.50 | Whole-number report: 90 | Frustration, because the raw value is below 90 |
| Oral WRP | 96.50 | Whole-number report: 97 | Instructional, because the raw value is below 97 |
| Oral WRP | 96.995 | Two-decimal display: 97.00 | Instructional, because the raw value is below 97 |
| Numeracy | 59.50 | Integer used for banding: 60 | Developing |
| Numeracy | 74.50 | Integer used for banding: 75 | Proficient |
| Numeracy | 89.50 | Integer used for banding: 90 | Advanced |

See `database_review/synthetic_decimal_boundary_examples.csv` and `.json` for executable-code outputs. The reviewer should decide whether these different rounding/classification policies meet the intended requirements before proposing changes. This handoff preserves their current behavior.

## 5. Supplementary machine learning

- `MLPredictionService` prepares features. Oral `reading_score` and `reading_accuracy` use the decimal WRP; oral comprehension remains null. Numeracy uses the integer general score; non-oral literacy reading score also uses that general score, while recorded comprehension can retain decimals.
- `AlgorithmEvaluationService::label()` supplies Literacy targets from the Phil-IRI result and Numeracy targets from the integer-band helper.
- Python `model_comparison.py` trains Decision Tree, Random Forest and SVM candidates using median imputation, learner-grouped selection/validation, and the available features. Training labels are not equivalent to a newly validated educational measurement.
- `api/main.py` predicts a learned class using `predict_proba()`, selects the largest class probability, and returns model metadata. Predictions can differ from deterministic score-band labels and do not replace saved official results.
- Model artifacts and datasets are deliberately omitted. The reviewer can inspect all implementation code without access to learner records or service keys. Source definitions alone cannot reconstruct an activated model's learned thresholds; that requires the exact trusted model artifact and its approved provenance.

## 6. ERD considerations

- `foreign_keys.csv` lists physically enforced relationships; `columns.csv` includes exact column types, nullability and key flags; `indexes.csv` identifies primary/unique/composite indexes.
- `ERD_FOREIGN_KEYS.mmd` shows physical relationships and PK/FK fields only. The complete 387-column structure is in SQL/CSV.
- JSON arrays such as competency prerequisites and framework polymorphic relations are logical relationships, not necessarily physical foreign keys. Check Eloquent models before adding them to the ERD.
- This schema was rebuilt from all 44 migrations in an isolated empty MySQL 8.0 database. It describes the current source revision, not a claim that every migration has been applied to the live server.
