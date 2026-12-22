# Decimal and floating-point SQL columns

| Table | Column | MySQL type | Nullable |
| --- | --- | --- | --- |
| learning_items | difficulty | double | NO |
| learning_recommendations | score | decimal(7,6) | NO |
| learning_review_attempts | theta_before | double | NO |
| learning_review_attempts | theta_after | double | NO |
| learning_review_attempts | difficulty | double | NO |
| learning_reviews | easiness | double | NO |
| learning_rewards | multiplier | double | NO |
| ml_predictions | confidence_score | decimal(5,4) | YES |

These SQL types do not all represent assessment percentages. Confidence, recommendation weights, review ease factors and Rasch ability/difficulty have different units. Reading percentages and levels are also saved inside `assessment_submissions.phil_iri` JSON; JSON members are not separate SQL columns.
