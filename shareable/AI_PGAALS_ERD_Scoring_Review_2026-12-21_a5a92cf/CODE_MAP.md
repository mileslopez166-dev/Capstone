# Code map

All paths below are relative to `Laravel_Project/`.

| Review area | File/folder | What to inspect |
| --- | --- | --- |
| Migrations and final structure | [database/migrations/](Laravel_Project/database/migrations/) | All 44 migrations; including later changes to earlier tables. |
| Model relationships and casts | [app/Models/](Laravel_Project/app/Models/) | Eloquent relationships, JSON casts and decimal/float casts. |
| Reading formulas and levels | [app/Support/PhilIri.php](Laravel_Project/app/Support/PhilIri.php) | calculate(), wordReadingLevel(), comprehensionLevel(), forSubmission(). |
| Whole-number score reporting | [app/Support/AssessmentScores.php](Laravel_Project/app/Support/AssessmentScores.php) | percentage(), average(), isConfirmed(). |
| Numeracy bands | [app/Support/NumeracyProficiency.php](Laravel_Project/app/Support/NumeracyProficiency.php) | forSubmission(), forPercentage(), BANDS and target limitation. |
| Assessment submission and saving | [app/Http/Controllers/AssessmentController.php](Laravel_Project/app/Http/Controllers/AssessmentController.php) | Question scoring, saved results and assessment workflows. |
| Teacher oral review | [app/Http/Controllers/Teacher/PhilIriController.php](Laravel_Project/app/Http/Controllers/Teacher/PhilIriController.php) | Reviewed miscues and saved Phil-IRI profile. |
| Worksheet grading | [app/Support/NumeracyWorksheetGrader.php](Laravel_Project/app/Support/NumeracyWorksheetGrader.php) | Server-side answer checking. |
| Worksheet-to-result record | [app/Support/NumeracyAttemptScorer.php](Laravel_Project/app/Support/NumeracyAttemptScorer.php) | Stores correct_count, question_count, points and possible_points. |
| ML feature extraction and prediction saving | [app/Support/MLPredictionService.php](Laravel_Project/app/Support/MLPredictionService.php) | assessmentFeatures(), features(), previousScore(), predictForSubmission(). |
| Training labels and evaluation export | [app/Support/AlgorithmEvaluationService.php](Laravel_Project/app/Support/AlgorithmEvaluationService.php) | label() uses PhilIri or NumeracyProficiency; exports features to Python. |
| Decision Tree / Random Forest / SVM training | [ai_pgaals_ml/training/model_comparison.py](Laravel_Project/ai_pgaals_ml/training/model_comparison.py) | candidates(), prepare(), compare_models(), learner-grouped validation. |
| Prediction API | [ai_pgaals_ml/api/main.py](Laravel_Project/ai_pgaals_ml/api/main.py) | Input validation, model loading and predict_proba(). |
| Result JSON storage | [app/Models/AssessmentSubmission.php](Laravel_Project/app/Models/AssessmentSubmission.php) | phil_iri, answers, question_snapshot and selection_context casts. |
| ML result storage | [app/Models/MLPrediction.php](Laravel_Project/app/Models/MLPrediction.php) | Prediction, confidence and input-data casts. |
| Recommendation ranking | [app/Support/LearningRecommender.php](Laravel_Project/app/Support/LearningRecommender.php) | Separate activity-ranking logic; not a reading-level formula. |
| Practice algorithms | [app/Support/RaschMeasurement.php](Laravel_Project/app/Support/RaschMeasurement.php) | Separate practice ability estimation; not the official assessment classification. |

Relevant existing checks are in `tests/Unit/PhilIriTest.php`, `tests/Unit/NumeracyProficiencyTest.php`, `tests/Unit/MLPredictionFeaturesTest.php`, `tests/Feature/PhilIriScoringTest.php`, `tests/Feature/AssessmentScoreReportingTest.php`, `tests/Feature/MLPredictionServiceTest.php`, and `tests/Feature/AiAlgorithmManagementTest.php`. Their records and passwords are synthetic test fixtures, not exported pupil accounts.
